<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class PharmacyGeocoder
{
    private const CITY_COORDINATES = [
        'tunis' => [36.8065, 10.1815],
        'ariana' => [36.8665, 10.1647],
        'ben arous' => [36.7531, 10.2189],
        'manouba' => [36.8101, 10.0956],
        'sfax' => [34.7406, 10.7603],
        'sousse' => [35.8256, 10.6369],
        'monastir' => [35.7770, 10.8262],
        'nabeul' => [36.4561, 10.7376],
        'bizerte' => [37.2744, 9.8739],
        'kairouan' => [35.6781, 10.0963],
        'gabes' => [33.8815, 10.0982],
        'gafsa' => [34.4250, 8.7842],
        'mahdia' => [35.5047, 11.0622],
        'medenine' => [33.3549, 10.5055],
        'tozeur' => [33.9197, 8.1335],
        'kebili' => [33.7044, 8.9690],
        'tataouine' => [32.9297, 10.4518],
        'jendouba' => [36.5011, 8.7802],
        'beja' => [36.7256, 9.1817],
        'le kef' => [36.1822, 8.7148],
        'kef' => [36.1822, 8.7148],
        'siliana' => [36.0833, 9.3708],
        'kasserine' => [35.1676, 8.8365],
        'sidi bouzid' => [35.0382, 9.4858],
        'zaghouan' => [36.4029, 10.1429],
    ];

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function geocode(?string $address, ?string $city = null): ?array
    {
        $query = trim(implode(' ', array_filter([$address, $city, 'Tunisie'])));
        $fallback = $this->fallbackCoordinates($city ?: $address);

        if ($query === 'Tunisie') {
            return $fallback;
        }

        try {
            $response = $this->httpClient->request('GET', 'https://nominatim.openstreetmap.org/search', [
                'query' => [
                    'q' => $query,
                    'format' => 'json',
                    'limit' => 1,
                    'countrycodes' => 'tn',
                ],
                'headers' => [
                    'User-Agent' => 'MindSphere/1.0 pharmacy geocoder',
                ],
                'timeout' => 6,
            ]);

            $payload = $response->toArray(false);
            if (isset($payload[0]['lat'], $payload[0]['lon'])) {
                return [
                    'lat' => (float) $payload[0]['lat'],
                    'lng' => (float) $payload[0]['lon'],
                ];
            }
        } catch (\Throwable) {
            return $fallback;
        }

        return $fallback;
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function fallbackCoordinates(?string $value): ?array
    {
        $normalized = $this->normalize((string) $value);
        if ($normalized === '') {
            return null;
        }

        foreach (self::CITY_COORDINATES as $city => [$lat, $lng]) {
            if (str_contains($normalized, $city)) {
                return ['lat' => $lat, 'lng' => $lng];
            }
        }

        return null;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['é', 'è', 'ê', 'à', 'ù', 'î', 'ï', 'ô'], ['e', 'e', 'e', 'a', 'u', 'i', 'i', 'o'], $value);

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }
}
