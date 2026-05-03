<?php

namespace App\Controller;

use App\Entity\Pharmacy;
use App\Entity\PharmacyOrder;
use App\Entity\PharmacyOrderItem;
use App\Entity\PharmacyStock;
use App\Entity\Prescription;
use App\Entity\User;
use App\Form\PharmacyStockType;
use App\Form\PharmacyType;
use App\Form\PrescriptionType;
use App\Repository\PharmacyRepository;
use App\Repository\PharmacyOrderRepository;
use App\Repository\PharmacyStockRepository;
use App\Repository\PrescriptionRepository;
use App\Repository\UserRepository;
use App\Service\PharmacyGeocoder;
use App\Service\PharmacyMatcher;
use App\Service\PrescriptionAiReader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/pharmacie')]
#[IsGranted('ROLE_USER')]
class PharmacyController extends AbstractController
{
    #[Route('', name: 'app_pharmacy_index', methods: ['GET'])]
    #[Route('/mes-ordonnances', name: 'app_pharmacy_my_prescriptions', methods: ['GET'])]
    public function index(
        PrescriptionRepository $prescriptionRepository,
        PharmacyRepository $pharmacyRepository,
        PharmacyOrderRepository $orderRepository,
        PharmacyStockRepository $stockRepository,
    ): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $managedPharmacy = $pharmacyRepository->findOneManagedBy($user);

        return $this->render('pharmacy/index.html.twig', [
            'prescriptions' => $prescriptionRepository->findVisibleForUser($user),
            'pharmacies' => $pharmacyRepository->findActiveOrdered(),
            'orders' => $this->isGranted('ROLE_ADMIN')
                ? $orderRepository->findAllOrdered()
                : ($managedPharmacy ? $orderRepository->findForPharmacyOrdered($managedPharmacy) : $orderRepository->findByPatientOrdered($user)),
            'managedPharmacy' => $managedPharmacy,
            'stocks' => $managedPharmacy ? $stockRepository->findByPharmacyOrdered($managedPharmacy) : [],
        ]);
    }

    #[Route('/ordonnance/new', name: 'app_pharmacy_prescription_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_PRACTITIONER')]
    public function newPrescription(
        Request $request,
        UserRepository $userRepository,
        PrescriptionAiReader $aiReader,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $doctor */
        $doctor = $this->getUser();
        $patients = $userRepository->findPatientsLinkedToPractitioner($doctor);

        if ($patients === []) {
            $patients = array_values(array_filter(
                $userRepository->findAll(),
                static fn (User $user): bool => !in_array('ROLE_PRACTITIONER', $user->getRoles(), true)
                    && !in_array('ROLE_ADMIN', $user->getRoles(), true)
                    && !in_array('ROLE_PHARMACIST', $user->getRoles(), true)
            ));
        }

        $prescription = new Prescription();
        $prescription->setDoctor($doctor);

        $form = $this->createForm(PrescriptionType::class, $prescription, ['patients' => $patients]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $analysis = $aiReader->analyze((string) $prescription->getContent());
            } catch (\Throwable) {
                $analysis = [
                    'medications' => [],
                    'summary' => 'Ordonnance creee. Extraction automatique indisponible, le pharmacien consultera le contenu original.',
                ];
            }

            $prescription->setMedications($analysis['medications']);
            $prescription->setAiSummary($analysis['summary']);
            $prescription->setDoctor($doctor);
            $prescription->setDoctorSignature('Dr '.$doctor->getNom());
            $prescription->setStatus(Prescription::STATUS_SENT_TO_PATIENT);

            $entityManager->persist($prescription);
            $entityManager->flush();

            $this->addFlash('success', 'Ordonnance creee et lue par IA.');

            return $this->redirectToRoute('app_pharmacy_prescription_show', ['id' => $prescription->getId()]);
        }

        return $this->render('pharmacy/prescription_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Nouvelle ordonnance',
        ]);
    }

    #[Route('/ordonnance/{id}', name: 'app_pharmacy_prescription_show', methods: ['GET'])]
    public function showPrescription(Prescription $prescription, PharmacyMatcher $matcher, PharmacyGeocoder $geocoder, Request $request): Response
    {
        $this->denyUnlessCanViewPrescription($prescription);

        $latitude = $request->query->get('lat') !== null ? (float) $request->query->get('lat') : null;
        $longitude = $request->query->get('lng') !== null ? (float) $request->query->get('lng') : null;
        $locationQuery = trim((string) $request->query->get('q', ''));

        if (($latitude === null || $longitude === null) && $locationQuery !== '') {
            $coordinates = $geocoder->geocode($locationQuery);
            if ($coordinates !== null) {
                $latitude = $coordinates['lat'];
                $longitude = $coordinates['lng'];
            }
        }

        return $this->render('pharmacy/prescription_show.html.twig', [
            'prescription' => $prescription,
            'matches' => $matcher->match($prescription->getMedications() ?? [], $latitude, $longitude),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'locationQuery' => $locationQuery,
            'canSendToPharmacy' => $prescription->getPatient()?->getId() === $this->getUser()?->getId(),
        ]);
    }

    #[Route('/ordonnance/{id}/pdf', name: 'app_pharmacy_prescription_pdf', methods: ['GET'])]
    public function prescriptionPdf(Prescription $prescription): Response
    {
        $this->denyUnlessCanViewPrescription($prescription);

        return $this->render('pharmacy/prescription_pdf.html.twig', [
            'prescription' => $prescription,
        ]);
    }

    #[Route('/ordonnance/{id}/envoyer-pharmacie', name: 'app_pharmacy_prescription_send_partner', methods: ['POST'])]
    public function sendToPartnerPharmacy(
        Prescription $prescription,
        Request $request,
        PharmacyRepository $pharmacyRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($prescription->getPatient()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('send_prescription_'.$prescription->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_pharmacy_prescription_show', ['id' => $prescription->getId()]);
        }

        if ($request->request->get('consent') !== '1') {
            $this->addFlash('error', 'Votre accord est obligatoire avant l envoi a une pharmacie partenaire.');

            return $this->redirectToRoute('app_pharmacy_prescription_show', ['id' => $prescription->getId()]);
        }

        $pharmacy = $pharmacyRepository->find((int) $request->request->get('pharmacy_id'));
        if (!$pharmacy instanceof Pharmacy || !$pharmacy->isActive() || !$pharmacy->isPartner()) {
            $this->addFlash('error', 'Veuillez selectionner une pharmacie partenaire active.');

            return $this->redirectToRoute('app_pharmacy_prescription_show', ['id' => $prescription->getId()]);
        }

        $order = new PharmacyOrder();
        $order->setPrescription($prescription);
        $order->setPatient($user);
        $order->setPharmacy($pharmacy);
        $deliveryType = (string) $request->request->get('delivery_type', 'PICKUP');
        $deliveryAddress = trim((string) $request->request->get('delivery_address'));
        $city = trim((string) $request->request->get('city'));
        $phone = trim((string) $request->request->get('phone'));

        if ($deliveryType === 'DELIVERY' && ($deliveryAddress === '' || $phone === '')) {
            $this->addFlash('error', 'Adresse complete et telephone sont obligatoires pour la livraison.');

            return $this->redirectToRoute('app_pharmacy_prescription_show', ['id' => $prescription->getId()]);
        }

        if ($deliveryType === 'PICKUP' && $phone === '') {
            $phone = (string) $user->getTelephone();
        }

        $order->setStatus(PharmacyOrder::STATUS_SENT_TO_PHARMACY);
        $order->setDeliveryType($deliveryType);
        $order->setDeliveryAddress($deliveryAddress !== '' ? $deliveryAddress : $user->getAdresse());
        $order->setCity($city !== '' ? $city : null);
        $order->setPhone($phone !== '' ? $phone : null);
        $order->setDeliveryNotes(trim((string) $request->request->get('delivery_notes')) ?: null);

        foreach ($prescription->getMedications() ?? [] as $medication) {
            $name = trim((string) ($medication['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $item = new PharmacyOrderItem();
            $item->setMedicineName($name);
            $order->addItem($item);
        }

        $prescription->setStatus(Prescription::STATUS_SENT_TO_PARTNER_PHARMACY);
        $entityManager->persist($order);
        $entityManager->flush();

        $this->addFlash('success', 'Votre ordonnance a ete envoyee uniquement a la pharmacie selectionnee.');

        return $this->redirectToRoute('app_pharmacy_order_show', ['id' => $order->getId()]);
    }

    #[Route('/commande/{id}', name: 'app_pharmacy_order_show', methods: ['GET'])]
    public function showOrder(PharmacyOrder $order): Response
    {
        $this->denyUnlessCanViewOrder($order);

        return $this->render('pharmacy/order_show.html.twig', [
            'order' => $order,
        ]);
    }

    #[Route('/commande/{id}/statut', name: 'app_pharmacy_order_status', methods: ['POST'])]
    public function updateOrderStatus(
        PharmacyOrder $order,
        Request $request,
        EntityManagerInterface $entityManager,
        PharmacyStockRepository $stockRepository,
    ): Response {
        $this->denyUnlessCanManageOrder($order);
        $previousStatus = $order->getStatus();

        if (!$this->isCsrfTokenValid('order_status_'.$order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_pharmacy_order_show', ['id' => $order->getId()]);
        }

        $status = (string) $request->request->get('status');
        $allowed = [
            PharmacyOrder::STATUS_ACCEPTED_BY_PHARMACY,
            PharmacyOrder::STATUS_SENT_TO_PHARMACY,
            PharmacyOrder::STATUS_REFUSED_BY_PHARMACY,
            PharmacyOrder::STATUS_MEDICATION_UNAVAILABLE,
            PharmacyOrder::STATUS_ALTERNATIVE_PROPOSED,
            PharmacyOrder::STATUS_PREPARING,
            PharmacyOrder::STATUS_READY_FOR_PICKUP,
            PharmacyOrder::STATUS_OUT_FOR_DELIVERY,
            PharmacyOrder::STATUS_DELIVERED,
            PharmacyOrder::STATUS_CANCELLED,
        ];

        if (!in_array($status, $allowed, true)) {
            $this->addFlash('error', 'Statut inconnu.');

            return $this->redirectToRoute('app_pharmacy_order_show', ['id' => $order->getId()]);
        }

        $order->setStatus($status);
        $order->setPharmacyNote(trim((string) $request->request->get('pharmacy_note')) ?: $order->getPharmacyNote());
        $order->setDeliveryFee($request->request->get('delivery_fee') !== null && $request->request->get('delivery_fee') !== '' ? (float) $request->request->get('delivery_fee') : $order->getDeliveryFee());
        $order->setEstimatedTime(trim((string) $request->request->get('estimated_time')) ?: $order->getEstimatedTime());

        $total = 0.0;
        foreach ($order->getItems() as $item) {
            $itemId = (string) $item->getId();
            $available = $request->request->all('available');
            $prices = $request->request->all('price');
            $notes = $request->request->all('item_note');
            $item->setAvailable(isset($available[$itemId]));
            if (isset($prices[$itemId]) && $prices[$itemId] !== '') {
                $item->setPrice((float) $prices[$itemId]);
                $total += (float) $prices[$itemId];
            }
            if (isset($notes[$itemId])) {
                $item->setNote(trim((string) $notes[$itemId]) ?: null);
            }
        }

        if ($request->request->get('total_price') !== null && $request->request->get('total_price') !== '') {
            $order->setTotalPrice((float) $request->request->get('total_price'));
        } elseif ($total > 0) {
            $order->setTotalPrice($total + (float) ($order->getDeliveryFee() ?? 0));
        }

        if ($status === PharmacyOrder::STATUS_DELIVERED && $previousStatus !== PharmacyOrder::STATUS_DELIVERED) {
            $this->decrementDeliveredStock($order, $stockRepository);
        }

        $entityManager->flush();
        $this->addFlash('success', 'Commande pharmacie mise a jour.');

        return $this->redirectToRoute('app_pharmacy_order_show', ['id' => $order->getId()]);
    }

    #[Route('/api/ordonnance/{id}/match', name: 'api_pharmacy_prescription_match', methods: ['GET'])]
    public function apiMatch(Prescription $prescription, PharmacyMatcher $matcher, PharmacyGeocoder $geocoder, Request $request): JsonResponse
    {
        $this->denyUnlessCanViewPrescription($prescription);

        $latitude = $request->query->get('lat') !== null ? (float) $request->query->get('lat') : null;
        $longitude = $request->query->get('lng') !== null ? (float) $request->query->get('lng') : null;
        $locationQuery = trim((string) $request->query->get('q', ''));

        if (($latitude === null || $longitude === null) && $locationQuery !== '') {
            $coordinates = $geocoder->geocode($locationQuery);
            if ($coordinates !== null) {
                $latitude = $coordinates['lat'];
                $longitude = $coordinates['lng'];
            }
        }

        $matches = $matcher->match($prescription->getMedications() ?? [], $latitude, $longitude);

        return $this->json([
            'prescription_id' => $prescription->getId(),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'medications' => $prescription->getMedications() ?? [],
            'matches' => array_map(static function (array $match): array {
                /** @var Pharmacy $pharmacy */
                $pharmacy = $match['pharmacy'];

                return [
                    'id' => $pharmacy->getId(),
                    'name' => $pharmacy->getName(),
                    'address' => $pharmacy->getAddress(),
                    'phone' => $pharmacy->getPhone(),
                    'latitude' => $pharmacy->getLatitude(),
                    'longitude' => $pharmacy->getLongitude(),
                    'coverage' => $match['coverage'],
                    'distance_km' => $match['distance_km'],
                    'available' => $match['available'],
                    'missing' => $match['missing'],
                    'maps_url' => $match['maps_url'],
                ];
            }, $matches),
        ]);
    }

    #[Route('/pharmacies/new', name: 'app_pharmacy_new', methods: ['GET', 'POST'])]
    public function newPharmacy(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
        PharmacyGeocoder $geocoder,
    ): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $pharmacy = new Pharmacy();
        $pharmacists = array_values(array_filter(
            $userRepository->findAll(),
            static fn (User $user): bool => in_array('ROLE_PHARMACIST', $user->getRoles(), true)
        ));

        $form = $this->createForm(PharmacyType::class, $pharmacy, ['pharmacists' => $pharmacists]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($pharmacy->getLatitude() === null || $pharmacy->getLongitude() === null) {
                $coordinates = $geocoder->geocode($pharmacy->getAddress(), $pharmacy->getCity());
                if ($coordinates !== null) {
                    $pharmacy->setLatitude($coordinates['lat']);
                    $pharmacy->setLongitude($coordinates['lng']);
                }
            }

            $entityManager->persist($pharmacy);
            $entityManager->flush();
            $this->addFlash('success', 'Pharmacie ajoutee. Les coordonnees sont detectees automatiquement quand possible.');

            return $this->redirectToRoute('app_pharmacy_index');
        }

        return $this->render('pharmacy/pharmacy_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Nouvelle pharmacie',
        ]);
    }

    #[Route('/stocks/new', name: 'app_pharmacy_stock_new', methods: ['GET', 'POST'])]
    public function newStock(Request $request, EntityManagerInterface $entityManager, PharmacyRepository $pharmacyRepository): Response
    {
        $this->denyUnlessStockManager();

        /** @var User $user */
        $user = $this->getUser();
        $managedPharmacy = $pharmacyRepository->findOneManagedBy($user);
        $pharmacies = $managedPharmacy ? [$managedPharmacy] : [];

        if ($managedPharmacy === null) {
            $this->addFlash('error', 'Aucune pharmacie ne vous est associee. Contactez l administrateur.');

            return $this->redirectToRoute('app_pharmacy_index');
        }

        $stock = new PharmacyStock();
        $stock->setPharmacy($managedPharmacy);

        $form = $this->createForm(PharmacyStockType::class, $stock, ['pharmacies' => $pharmacies]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $stock->setPharmacy($managedPharmacy);
            $stock->setMedicationName((string) $stock->getMedicationName());
            $stock->setUpdatedAt(new \DateTime());
            $entityManager->persist($stock);
            $entityManager->flush();
            $this->addFlash('success', 'Stock medicament ajoute.');

            return $this->redirectToRoute('app_pharmacy_index');
        }

        return $this->render('pharmacy/stock_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Ajouter un stock',
        ]);
    }

    #[Route('/stocks/{id}/edit', name: 'app_pharmacy_stock_edit', methods: ['GET', 'POST'])]
    public function editStock(
        PharmacyStock $stock,
        Request $request,
        EntityManagerInterface $entityManager,
        PharmacyRepository $pharmacyRepository,
    ): Response {
        $this->denyUnlessStockManager();

        /** @var User $user */
        $user = $this->getUser();
        $managedPharmacy = $pharmacyRepository->findOneManagedBy($user);

        if ($managedPharmacy === null || $stock->getPharmacy()?->getId() !== $managedPharmacy->getId()) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(PharmacyStockType::class, $stock, ['pharmacies' => [$managedPharmacy]]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $stock->setPharmacy($managedPharmacy);
            $stock->setMedicationName((string) $stock->getMedicationName());
            $stock->setUpdatedAt(new \DateTime());
            $entityManager->flush();
            $this->addFlash('success', 'Stock medicament mis a jour.');

            return $this->redirectToRoute('app_pharmacy_index');
        }

        return $this->render('pharmacy/stock_form.html.twig', [
            'form' => $form->createView(),
            'pageTitle' => 'Modifier un stock',
        ]);
    }

    #[Route('/api/pharmacies', name: 'api_pharmacy_list', methods: ['GET'])]
    public function apiPharmacies(PharmacyRepository $pharmacyRepository, PharmacyStockRepository $stockRepository): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json([
            'items' => array_map(function (Pharmacy $pharmacy) use ($stockRepository, $user): array {
                $canSeeStock = $pharmacy->getPharmacist()?->getId() === $user->getId();

                return [
                'id' => $pharmacy->getId(),
                'name' => $pharmacy->getName(),
                'address' => $pharmacy->getAddress(),
                'phone' => $pharmacy->getPhone(),
                'latitude' => $pharmacy->getLatitude(),
                'longitude' => $pharmacy->getLongitude(),
                'stocks' => $canSeeStock ? array_map(static fn (PharmacyStock $stock): array => [
                    'medication' => $stock->getMedicationName(),
                    'dosage' => $stock->getDosage(),
                    'quantity' => $stock->getQuantity(),
                    'price' => $stock->getPrice(),
                ], $stockRepository->findByPharmacyOrdered($pharmacy)) : [],
                ];
            }, $pharmacyRepository->findActiveOrdered()),
        ]);
    }

    private function denyUnlessCanViewPrescription(Prescription $prescription): void
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($this->isGranted('ROLE_ADMIN') || $prescription->getPatient()?->getId() === $user->getId() || $prescription->getDoctor()?->getId() === $user->getId()) {
            return;
        }

        throw $this->createAccessDeniedException();
    }

    private function denyUnlessCanViewOrder(PharmacyOrder $order): void
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($this->isGranted('ROLE_ADMIN') || $order->getPatient()?->getId() === $user->getId() || $order->getPrescription()?->getDoctor()?->getId() === $user->getId() || $order->getPharmacy()?->getPharmacist()?->getId() === $user->getId()) {
            return;
        }

        throw $this->createAccessDeniedException();
    }

    private function denyUnlessCanManageOrder(PharmacyOrder $order): void
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($order->getPharmacy()?->getPharmacist()?->getId() === $user->getId()) {
            return;
        }

        throw $this->createAccessDeniedException();
    }

    private function denyUnlessPharmacyManager(): void
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
    }

    private function denyUnlessStockManager(): void
    {
        if (!$this->isGranted('ROLE_PHARMACIST')) {
            throw $this->createAccessDeniedException();
        }
    }

    private function decrementDeliveredStock(PharmacyOrder $order, PharmacyStockRepository $stockRepository): void
    {
        $pharmacy = $order->getPharmacy();
        if (!$pharmacy instanceof Pharmacy) {
            return;
        }

        foreach ($order->getItems() as $item) {
            if (!$item->isAvailable()) {
                continue;
            }

            $requested = PharmacyStock::normalizeMedication((string) $item->getMedicineName());
            foreach ($stockRepository->findByPharmacyOrdered($pharmacy) as $stock) {
                $stockName = (string) $stock->getMedicationNormalized();
                if ($stock->getQuantity() <= 0) {
                    continue;
                }

                if ($stockName === $requested || str_contains($stockName, $requested) || str_contains($requested, $stockName)) {
                    $stock->setQuantity(max(0, $stock->getQuantity() - 1));
                    $stock->setUpdatedAt(new \DateTime());
                    break;
                }
            }
        }
    }
}
