<?php

/*
 * VSA-Formular «Übertritt Primarstufe – Sekundarstufe (Zuteilungsentscheid 2)», Vektor-PDF aus scripts/formulare_erzeugen.py (U26, U27). Anforderungsstufen I/II/III nur bei Niveaufächern im Sek-Modell (#124), sonst leer (U9).
 * Koordinaten in Millimetern ab der linken oberen Ecke (A4), vermessen an der Vorlage (Linien und Kästchen).
 * Prüfsumme der Vorlage: Test FormPdfTest; Felder und Werte: App\Transition\Form\FormPdf.
 */

return [
    'template' => 'resources/forms/ze2.pdf',
    'sha256' => '20805062cd9866c276433db2949d0c243ca897ee02e09518543534bee4300d6c',
    'page' => 1,
    'title' => 'Übertritt Primarstufe – Sekundarstufe (Zuteilungsentscheid 2)',
    'fields' => [
        'municipality' => ['type' => 'text', 'x' => 111, 'y' => 55.2, 'w' => 83.6, 'h' => 4.2],
        'school' => ['type' => 'text', 'x' => 111, 'y' => 60.6, 'w' => 83.6, 'h' => 4.2],
        'teacher_family_name' => ['type' => 'text', 'x' => 39.1, 'y' => 73.5, 'w' => 40.8, 'h' => 4.2],
        'teacher_given_name' => ['type' => 'text', 'x' => 98.4, 'y' => 73.5, 'w' => 40.8, 'h' => 4.2],
        'teacher_phone' => ['type' => 'text', 'x' => 157.8, 'y' => 73.5, 'w' => 38.7, 'h' => 4.2],
        'family_name' => ['type' => 'text', 'x' => 39.1, 'y' => 86.5, 'w' => 40.8, 'h' => 4.2],
        'given_name' => ['type' => 'text', 'x' => 98.4, 'y' => 86.5, 'w' => 40.8, 'h' => 4.2],
        'birth_year' => ['type' => 'text', 'x' => 157.8, 'y' => 86.5, 'w' => 11.6, 'h' => 4.2, 'align' => 'C'],
        'class' => ['type' => 'text', 'x' => 184.9, 'y' => 86.5, 'w' => 11.6, 'h' => 4.2, 'align' => 'C'],
        'conversation_on' => ['type' => 'text', 'x' => 124.4, 'y' => 97.9, 'w' => 25.1, 'h' => 4.2],
        'division_a' => ['type' => 'check', 'x' => 26.7, 'y' => 116.3, 'size' => 3.3],
        'division_b' => ['type' => 'check', 'x' => 26.7, 'y' => 121.7, 'size' => 3.3],
        // Anforderungsstufen I/II/III je Fach (#124), nur wenn die Schule Niveaufächer führt (sonst leer, U9)
        'level_mathematics_i' => ['type' => 'check', 'x' => 139.0, 'y' => 116.3, 'size' => 3.3],
        'level_mathematics_ii' => ['type' => 'check', 'x' => 158.9, 'y' => 116.3, 'size' => 3.3],
        'level_mathematics_iii' => ['type' => 'check', 'x' => 178.8, 'y' => 116.3, 'size' => 3.3],
        'level_german_i' => ['type' => 'check', 'x' => 139.0, 'y' => 121.6, 'size' => 3.3],
        'level_german_ii' => ['type' => 'check', 'x' => 158.9, 'y' => 121.6, 'size' => 3.3],
        'level_german_iii' => ['type' => 'check', 'x' => 178.8, 'y' => 121.6, 'size' => 3.3],
        'level_french_i' => ['type' => 'check', 'x' => 139.0, 'y' => 126.9, 'size' => 3.3],
        'level_french_ii' => ['type' => 'check', 'x' => 158.9, 'y' => 126.9, 'size' => 3.3],
        'level_french_iii' => ['type' => 'check', 'x' => 178.8, 'y' => 126.9, 'size' => 3.3],
        'level_english_i' => ['type' => 'check', 'x' => 139.0, 'y' => 132.2, 'size' => 3.3],
        'level_english_ii' => ['type' => 'check', 'x' => 158.9, 'y' => 132.2, 'size' => 3.3],
        'level_english_iii' => ['type' => 'check', 'x' => 178.8, 'y' => 132.2, 'size' => 3.3],
        'division_c' => ['type' => 'check', 'x' => 26.7, 'y' => 126.9, 'size' => 3.3],
        'conversation_remark' => ['type' => 'text', 'x' => 42.4, 'y' => 137.5, 'w' => 154.1, 'h' => 4.2],
        'decided_on' => ['type' => 'text', 'x' => 42.4, 'y' => 142.8, 'w' => 28.3, 'h' => 4.2],
        'agreed' => ['type' => 'check', 'x' => 25.4, 'y' => 166.2, 'size' => 3.3],
        'disagreed' => ['type' => 'check', 'x' => 25.4, 'y' => 171.2, 'size' => 3.3],
        'parents_declared_on' => ['type' => 'text', 'x' => 51.5, 'y' => 184.9, 'w' => 58.5, 'h' => 4.2],
    ],
    /*
     * Unterschriftsfelder für Deepsign ohne eigenes Formular der Schule (#124, M6, Entscheid A), nur bei Nichteinigung:
     * zwischen den Linien «Unterschrift Klassenlehrperson» (y 147.5), «Schulleitung» (y 152.8) und
     * «Sekundarlehrperson» (y 158.1) sowie über «Unterschrift(en) Eltern / Erziehungsberechtigte» (y 194.9).
     */
    'signatures' => [
        'ze2_teacher' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 2)', 'x' => 130.7, 'y' => 142.5, 'width' => 66.3, 'height' => 5.0],
        'ze2_school_head' => ['label' => 'Schulleitung Primarschule', 'x' => 130.7, 'y' => 147.8, 'width' => 66.3, 'height' => 5.0],
        'ze2_secondary_teacher' => ['label' => 'Lehrperson Sekundarschule', 'x' => 130.7, 'y' => 153.1, 'width' => 66.3, 'height' => 5.0],
        'ze2_parents' => ['label' => 'Eltern (Zuteilungsentscheid 2)', 'x' => 110.5, 'y' => 188.0, 'width' => 88.3, 'height' => 6.9],
    ],
    // Dokumentcode (#199): unten auf der Seite (frei ab 280 mm), QR 20 mm mit Ruhezone; nicht über Feldern (PaperCodeTest)
    'code' => ['qr' => ['x' => 154, 'y' => 272, 'size' => 20], 'text' => ['x' => 12, 'y' => 283]],
];
