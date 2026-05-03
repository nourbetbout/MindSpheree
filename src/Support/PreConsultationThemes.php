<?php

namespace App\Support;

final class PreConsultationThemes
{
    public const STRESS_ANXIETY = 1;
    public const SLEEP_RECOVERY = 2;
    public const MOOD_SOCIAL = 3;

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::STRESS_ANXIETY => [
                'id' => self::STRESS_ANXIETY,
                'key' => 'stress_anxiety',
                'label' => 'Stress et anxiete',
                'description' => 'Pour evaluer la charge mentale, les tensions et la capacite a faire face au stress.',
                'required_fields' => [
                    'anxiety_frequency',
                    'stress_intensity',
                    'physical_tension',
                    'panic_signals',
                    'coping_capacity',
                ],
            ],
            self::SLEEP_RECOVERY => [
                'id' => self::SLEEP_RECOVERY,
                'key' => 'sleep_recovery',
                'label' => 'Sommeil et recuperation',
                'description' => 'Pour explorer la qualite du sommeil, la fatigue et les habitudes de recuperation.',
                'required_fields' => [
                    'sleep_quality',
                    'sleep_duration',
                    'night_awakenings',
                    'energy_level',
                    'screen_use_before_sleep',
                    'restfulness',
                ],
            ],
            self::MOOD_SOCIAL => [
                'id' => self::MOOD_SOCIAL,
                'key' => 'mood_social',
                'label' => 'Humeur et vie sociale',
                'description' => 'Pour mieux comprendre l humeur generale, la motivation et le lien aux autres.',
                'required_fields' => [
                    'mood_level',
                    'motivation_level',
                    'social_contact',
                    'isolation_feeling',
                    'pleasure_level',
                    'concentration',
                ],
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function choices(): array
    {
        $choices = [];

        foreach (self::all() as $theme) {
            $choices[$theme['label']] = $theme['id'];
        }

        return $choices;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function byId(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        return self::all()[$id] ?? null;
    }

    /**
     * @return string[]
     */
    public static function requiredFieldsFor(?int $id): array
    {
        return self::byId($id)['required_fields'] ?? [];
    }

    public static function labelFor(?int $id): string
    {
        return self::byId($id)['label'] ?? 'Theme libre';
    }
}
