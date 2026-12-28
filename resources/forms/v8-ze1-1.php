<?php

/*
 * Zuteilungsentscheid 1, Vorlage V8 (28.12.2026, #825), Seite 1. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-ze1.pdf',
    'sha256' => '089366dc6948c982d68a043ee2db5cbccd37fe9ff4268081e43e542daabe07d0',
    'page' => 1,
    'title' => 'Zuteilungsentscheid 1',
    'fields' => [
        'municipality' => ['type' => 'text', 'x' => 11.1, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'school' => ['type' => 'text', 'x' => 74.9, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'school_year' => ['type' => 'text', 'x' => 138.8, 'y' => 66.1, 'w' => 60, 'h' => 4.6],
        'teacher_family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 90.3, 'w' => 59.3, 'h' => 4.6],
        'teacher_given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 90.3, 'w' => 59.3, 'h' => 4.6],
        'teacher_phone' => ['type' => 'text', 'x' => 138.8, 'y' => 90.3, 'w' => 60, 'h' => 4.6],
        'family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 114.6, 'w' => 59.3, 'h' => 4.6],
        'given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 114.6, 'w' => 59.3, 'h' => 4.6],
        'birth_year' => ['type' => 'text', 'x' => 138.8, 'y' => 114.6, 'w' => 29, 'h' => 4.6],
        'class' => ['type' => 'text', 'x' => 172.3, 'y' => 114.6, 'w' => 26.5, 'h' => 4.6],
        'gender_female' => ['type' => 'box', 'x' => 10.6, 'y' => 123.2, 'size' => 3.7],
        'gender_male' => ['type' => 'box', 'x' => 42.3, 'y' => 123.2, 'size' => 3.7],
        'division_a' => ['type' => 'box', 'x' => 10.6, 'y' => 160.1, 'size' => 3.7],
        'level_mathematics_i' => ['type' => 'box', 'x' => 146.4, 'y' => 160.1, 'size' => 3.7],
        'level_mathematics_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 160.1, 'size' => 3.7],
        'level_mathematics_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 160.1, 'size' => 3.7],
        'division_b' => ['type' => 'box', 'x' => 10.6, 'y' => 166.4, 'size' => 3.7],
        'level_german_i' => ['type' => 'box', 'x' => 146.4, 'y' => 166.4, 'size' => 3.7],
        'level_german_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 166.4, 'size' => 3.7],
        'level_german_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 166.4, 'size' => 3.7],
        'division_c' => ['type' => 'box', 'x' => 10.6, 'y' => 172.7, 'size' => 3.7],
        'level_french_i' => ['type' => 'box', 'x' => 146.4, 'y' => 172.7, 'size' => 3.7],
        'level_french_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 172.7, 'size' => 3.7],
        'level_french_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 172.7, 'size' => 3.7],
        'level_english_i' => ['type' => 'box', 'x' => 146.4, 'y' => 179, 'size' => 3.7],
        'level_english_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 179, 'size' => 3.7],
        'level_english_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 179, 'size' => 3.7],
        'remarks' => ['type' => 'area', 'x' => 11.1, 'y' => 191.9, 'w' => 187.7, 'h' => 15.3],
        'gymnasium' => ['type' => 'box', 'x' => 74.4, 'y' => 221.8, 'size' => 3.7],
        'private_school' => ['type' => 'box', 'x' => 138.3, 'y' => 221.8, 'size' => 3.7],
        'has_attachments' => ['type' => 'box', 'x' => 10.6, 'y' => 230.4, 'size' => 3.7],
        'decided_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 263.3, 'w' => 59.3, 'h' => 5.6],
        // Sportschule (#324): die Vorlage hat kein Kästchen, darum als Text
        'sport_school' => ['type' => 'text', 'x' => 168, 'y' => 221.2, 'w' => 31, 'h' => 4.6, 'dash' => false],
    ] + $frame['fields'],
    'signatures' => [
        'ze1_teacher' => ['label' => 'Klassenlehrperson (Zuteilungsantrag)', 'page' => 1, 'x' => 74.4, 'y' => 251, 'width' => 124.9, 'height' => 18.3],
    ],
] + $frame;
