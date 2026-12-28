<?php

/*
 * Zuteilungsentscheid 2, Vorlage V8 (28.12.2026, #825), Seite 1. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-ze2.pdf',
    'sha256' => '9efc48f1001ea1c859e766538f77596d9fc97ffa3d05e386cd54a7e6fc23b206',
    'page' => 1,
    'title' => 'Zuteilungsentscheid 2',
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
        'conversation_on' => ['type' => 'text', 'x' => 11.1, 'y' => 146.4, 'w' => 59.3, 'h' => 4.6],
        'school_head_name' => ['type' => 'text', 'x' => 74.9, 'y' => 146.4, 'w' => 59.3, 'h' => 4.6],
        'secondary_teacher_name' => ['type' => 'text', 'x' => 138.8, 'y' => 146.4, 'w' => 60, 'h' => 4.6],
        'division_a' => ['type' => 'box', 'x' => 10.6, 'y' => 187.6, 'size' => 3.7],
        'level_mathematics_i' => ['type' => 'box', 'x' => 146.4, 'y' => 187.6, 'size' => 3.7],
        'level_mathematics_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 187.6, 'size' => 3.7],
        'level_mathematics_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 187.6, 'size' => 3.7],
        'division_b' => ['type' => 'box', 'x' => 10.6, 'y' => 193.9, 'size' => 3.7],
        'level_german_i' => ['type' => 'box', 'x' => 146.4, 'y' => 193.9, 'size' => 3.7],
        'level_german_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 193.9, 'size' => 3.7],
        'level_german_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 193.9, 'size' => 3.7],
        'division_c' => ['type' => 'box', 'x' => 10.6, 'y' => 200.2, 'size' => 3.7],
        'level_french_i' => ['type' => 'box', 'x' => 146.4, 'y' => 200.2, 'size' => 3.7],
        'level_french_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 200.2, 'size' => 3.7],
        'level_french_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 200.2, 'size' => 3.7],
        'level_english_i' => ['type' => 'box', 'x' => 146.4, 'y' => 206.5, 'size' => 3.7],
        'level_english_ii' => ['type' => 'box', 'x' => 168.3, 'y' => 206.5, 'size' => 3.7],
        'level_english_iii' => ['type' => 'box', 'x' => 190.1, 'y' => 206.5, 'size' => 3.7],
        'conversation_remark' => ['type' => 'area', 'x' => 11.1, 'y' => 218.8, 'w' => 123.2, 'h' => 14.6],
        'decided_place_date' => ['type' => 'text', 'x' => 138.8, 'y' => 227.4, 'w' => 60, 'h' => 5.6],
    ] + $frame['fields'],
    'signatures' => [
        'ze2_teacher' => ['label' => 'Klassenlehrperson', 'page' => 1, 'x' => 10.6, 'y' => 242.4, 'width' => 60.6, 'height' => 18.3],
        'ze2_school_head' => ['label' => 'Schulleitung Primarschule', 'page' => 1, 'x' => 74.7, 'y' => 242.4, 'width' => 60.6, 'height' => 18.3],
        'ze2_secondary_teacher' => ['label' => 'Lehrperson Sekundarschule', 'page' => 1, 'x' => 138.8, 'y' => 242.4, 'width' => 60.6, 'height' => 18.3],
    ],
] + $frame;
