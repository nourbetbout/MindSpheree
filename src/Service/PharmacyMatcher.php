<?php

namespace App\Service;

use App\Entity\Pharmacy;
use App\Entity\PharmacyStock;
use App\Repository\PharmacyRepository;
use App\Repository\PharmacyStockRepository;
use Location\Coordinate;
use Location\Distance\Haversine;

class PharmacyMatcher
{
    public function __construct(
        private readonly PharmacyRepository $pharmacyRepository,
        private readonly PharmacyStockRepository $stockRepository,
    ) {
    }

    /**
     * @param array<int, array{name?: string, dosage?: string}> $medications
     *
     * @return array<int, array<string, mixed>>
     */
    public function match(array $medications, ?float $latitude, ?float $longitude): array
    {
        $pharmacyMatches = [];
        $requested = $this->normalizeRequestedMedications($medications);

        foreach ($this->pharmacyRepository->findPartnerActiveOrdered() as $pharmacy) {
            $available = [];
            $missing = [];

            foreach ($requested as $medication) {
                $stock = $this->findStockForPharmacy($pharmacy, $medication['normalized']);
                if ($stock !== null) {
                    $available[] = [
                        'requested' => $medication['name'],
                        'stock_name' => $stock->getMedicationName(),
                        'dosage' => $stock->getDosage(),
                        'quantity' => $stock->getQuantity(),
                        'price' => $stock->getPrice(),
                    ];
                    continue;
                }

                $missing[] = $medication['name'];
            }

            $coverage = count($requested) > 0 ? (int) round((count($available) / count($requested)) * 100) : 0;
            $distanceKm = $this->distanceKm($pharmacy, $latitude, $longitude);
            $score = $coverage - min(25, (int) round(($distanceKm ?? 15) * 1.4));

            $pharmacyMatches[] = [
                'pharmacy' => $pharmacy,
                'coverage' => $coverage,
                'distance_km' => $distanceKm,
                'available' => $available,
                'missing' => $missing,
                'score' => $score,
                'maps_url' => $this->mapsUrl($pharmacy),
            ];
        }

        usort($pharmacyMatches, static function (array $left, array $right): int {
            if ($left['coverage'] !== $right['coverage']) {
                return $right['coverage'] <=> $left['coverage'];
            }

            return ($left['distance_km'] ?? 9999) <=> ($right['distance_km'] ?? 9999);
        });

        return array_slice($pharmacyMatches, 0, 8);
    }

    /**
     * @param array<int, array{name?: string}> $medications
     *
     * @return array<int, array{name: string, normalized: string}>
     */
    private function normalizeRequestedMedications(array $medications): array
    {
        $requested = [];
        foreach ($medications as $medication) {
            $name = trim((string) ($medication['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $requested[] = [
                'name' => $name,
                'normalized' => PharmacyStock::normalizeMedication($name),
            ];
        }

        return $requested;
    }

    private function findStockForPharmacy(Pharmacy $pharmacy, string $normalizedMedication): ?PharmacyStock
    {
        foreach ($this->stockRepository->findByPharmacyOrdered($pharmacy) as $stock) {
            $stockName = (string) $stock->getMedicationNormalized();
            if ($stock->getQuantity() > 0 && ($stockName === $normalizedMedication || str_contains($stockName, $normalizedMedication) || str_contains($normalizedMedication, $stockName))) {
                return $stock;
            }
        }

        return null;
    }

    private function distanceKm(Pharmacy $pharmacy, ?float $latitude, ?float $longitude): ?float
    {
        if ($latitude === null || $longitude === null || $pharmacy->getLatitude() === null || $pharmacy->getLongitude() === null) {
            return null;
        }

        $calculator = new Haversine();
        $meters = $calculator->getDistance(
            new Coordinate($latitude, $longitude),
            new Coordinate($pharmacy->getLatitude(), $pharmacy->getLongitude())
        );

        return round($meters / 1000, 2);
    }

    private function mapsUrl(Pharmacy $pharmacy): string
    {
        if ($pharmacy->getLatitude() !== null && $pharmacy->getLongitude() !== null) {
            return sprintf('https://www.google.com/maps/search/?api=1&query=%F,%F', $pharmacy->getLatitude(), $pharmacy->getLongitude());
        }

        $query = trim(sprintf('%s %s %s Tunisie', $pharmacy->getName(), $pharmacy->getAddress(), $pharmacy->getCity() ?? ''));

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
    }
}
