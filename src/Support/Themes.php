<?php
declare(strict_types=1);

namespace App\Support;

/** Farbsets je Mandant (E-029). Werte für die Vorschau; die Gestaltung selbst steht in public/assets/app.css ([data-theme]). */
final class Themes
{
    public const DEFAULT = 'hafenblau';

    /** Schlüssel => [Bezeichnung, Akzent, Akzent hell, Zweitfarbe, Seitenleiste] */
    public const SETS = [
        'hafenblau' => ['Hafenblau', '#1f5fbf', '#e6efff', '#f2a33a', '#ffffff'],
        'petrol' => ['Petrol', '#0b6e69', '#e0f3f1', '#f4b942', '#0b3d3b'],
        'leuchtturm' => ['Leuchtturm', '#b3261e', '#fde8e6', '#1f5fbf', '#ffffff'],
        'seegras' => ['Seegras', '#2e7d32', '#e6f4e7', '#f29f05', '#ffffff'],
        'sonnenuntergang' => ['Sonnenuntergang', '#b45309', '#fef6ec', '#7c3aed', '#3b1d0a'],
        'flieder' => ['Flieder', '#6d28d9', '#f0e9fe', '#f59e0b', '#ffffff'],
        'koralle' => ['Koralle', '#be185d', '#fde7f1', '#0e7490', '#ffffff'],
        'nordsee' => ['Nordsee', '#3d5a80', '#e8eef6', '#ee6c4d', '#293f5c'],
        'sandstrand' => ['Sandstrand', '#8b5e34', '#f6ece1', '#2a7f8f', '#fffaf3'],
        'tiefsee' => ['Tiefsee', '#1e40af', '#e6ecfc', '#22d3ee', '#0f1b3d'],
        'kiefer' => ['Kiefer', '#166534', '#e3f3e8', '#eab308', '#12301d'],
        'abendrot' => ['Abendrot', '#9f1239', '#fbe6ec', '#f59e0b', '#3a0b18'],
        'lagune' => ['Lagune', '#0e7490', '#e0f4f8', '#f97316', '#ffffff'],
        'bernstein' => ['Bernstein', '#a16207', '#fdf7e6', '#1d4ed8', '#ffffff'],
        'graphit' => ['Graphit', '#374151', '#eceef2', '#10b981', '#1f2937'],
    ];

    public static function valid(?string $key): string
    {
        return isset(self::SETS[$key ?? '']) ? (string)$key : self::DEFAULT;
    }
}
