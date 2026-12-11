<?php

/*
 * VSA-Formular «Übertritt Primarstufe – Sekundarstufe (Zuteilungsentscheid 1)», Vektor-PDF aus scripts/formulare_erzeugen.py (U26, U27). Anforderungsstufen I/II/III nur bei Niveaufächern im Sek-Modell (#124), sonst leer (U9).
 * Koordinaten in Millimetern ab der linken oberen Ecke (A4), vermessen an der Vorlage (Linien und Kästchen).
 * Prüfsumme der Vorlage: Test FormPdfTest; Felder und Werte: App\Transition\Form\FormPdf.
 */

return [
    'template' => 'resources/forms/ze1.pdf',
    'sha256' => '5929d0909666ab4cb9908d631b73624b5508bf1a87627725b58cda05a9db44dc',
    'page' => 1,
    'title' => 'Übertritt Primarstufe – Sekundarstufe (Zuteilungsentscheid 1)',
    'fields' => [
        'municipality' => ['type' => 'text', 'x' => 113.5, 'y' => 52.8, 'w' => 83.6, 'h' => 4.2],
        'school' => ['type' => 'text', 'x' => 113.5, 'y' => 58.0, 'w' => 83.6, 'h' => 4.2],
        'teacher_family_name' => ['type' => 'text', 'x' => 41.6, 'y' => 69.9, 'w' => 40.7, 'h' => 4.2],
        'teacher_given_name' => ['type' => 'text', 'x' => 100.9, 'y' => 69.9, 'w' => 40.8, 'h' => 4.2],
        'teacher_phone' => ['type' => 'text', 'x' => 160.3, 'y' => 69.9, 'w' => 38.7, 'h' => 4.2],
        'family_name' => ['type' => 'text', 'x' => 41.6, 'y' => 82.9, 'w' => 40.7, 'h' => 4.2],
        'given_name' => ['type' => 'text', 'x' => 100.9, 'y' => 82.9, 'w' => 40.7, 'h' => 4.2],
        'birth_year' => ['type' => 'text', 'x' => 160.3, 'y' => 82.9, 'w' => 11.5, 'h' => 4.2, 'align' => 'C'],
        'class' => ['type' => 'text', 'x' => 187.4, 'y' => 82.9, 'w' => 11.6, 'h' => 4.2, 'align' => 'C'],
        'division_a' => ['type' => 'check', 'x' => 29.2, 'y' => 108.5, 'size' => 3.3],
        'division_b' => ['type' => 'check', 'x' => 29.2, 'y' => 113.8, 'size' => 3.3],
        // Anforderungsstufen I/II/III je Fach (#124), nur wenn die Schule Niveaufächer führt (sonst leer, U9)
        'level_mathematics_i' => ['type' => 'check', 'x' => 141.5, 'y' => 108.5, 'size' => 3.3],
        'level_mathematics_ii' => ['type' => 'check', 'x' => 161.4, 'y' => 108.5, 'size' => 3.3],
        'level_mathematics_iii' => ['type' => 'check', 'x' => 181.3, 'y' => 108.5, 'size' => 3.3],
        'level_german_i' => ['type' => 'check', 'x' => 141.5, 'y' => 113.7, 'size' => 3.3],
        'level_german_ii' => ['type' => 'check', 'x' => 161.4, 'y' => 113.7, 'size' => 3.3],
        'level_german_iii' => ['type' => 'check', 'x' => 181.3, 'y' => 113.7, 'size' => 3.3],
        'level_french_i' => ['type' => 'check', 'x' => 141.5, 'y' => 119.0, 'size' => 3.3],
        'level_french_ii' => ['type' => 'check', 'x' => 161.4, 'y' => 119.0, 'size' => 3.3],
        'level_french_iii' => ['type' => 'check', 'x' => 181.3, 'y' => 119.0, 'size' => 3.3],
        'level_english_i' => ['type' => 'check', 'x' => 141.5, 'y' => 124.3, 'size' => 3.3],
        'level_english_ii' => ['type' => 'check', 'x' => 161.4, 'y' => 124.3, 'size' => 3.3],
        'level_english_iii' => ['type' => 'check', 'x' => 181.3, 'y' => 124.3, 'size' => 3.3],
        'division_c' => ['type' => 'check', 'x' => 29.2, 'y' => 119.0, 'size' => 3.3],
        'decided_on' => ['type' => 'text', 'x' => 44.9, 'y' => 135.0, 'w' => 28.4, 'h' => 4.2],
        'conversation_on' => ['type' => 'text', 'x' => 128.5, 'y' => 147.9, 'w' => 70.5, 'h' => 4.2],
        'conversation_remark' => ['type' => 'text', 'x' => 44.9, 'y' => 153.3, 'w' => 154.1, 'h' => 4.2],
        'conversation_date' => ['type' => 'text', 'x' => 44.9, 'y' => 158.6, 'w' => 28.4, 'h' => 4.2],
        'agreed' => ['type' => 'check', 'x' => 27.9, 'y' => 171.4, 'size' => 3.3],
        'disagreed' => ['type' => 'check', 'x' => 27.9, 'y' => 175.6, 'size' => 3.3],
        'parents_declared_on' => ['type' => 'text', 'x' => 54.1, 'y' => 184.2, 'w' => 58.4, 'h' => 4.2],
    ],
    /*
     * Unterschriftsfelder für Deepsign, wenn die Schule kein eigenes Formular verwendet (#124, M6, Entscheid A): über den
     * Linien «Unterschrift Klassenlehrperson» (Linie y 163.2, darüber die Bemerkungslinie y 158.0) und «Unterschrift(en)
     * Eltern / Erziehungsberechtigte» (Linie y 194.0). Eigenes Dokument, Seite 1 (FormPdf::placementDecisionSignatures).
     */
    'signatures' => [
        'ze1_teacher' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 1)', 'x' => 133.2, 'y' => 157.6, 'width' => 66.3, 'height' => 5.6],
        'ze1_parents' => ['label' => 'Eltern (Zuteilungsentscheid 1)', 'x' => 113.0, 'y' => 187.2, 'width' => 88.3, 'height' => 6.8],
    ],
    // Dokumentcode (#199): unten auf der Seite (frei ab 280 mm), QR 20 mm mit Ruhezone; nicht über Feldern (PaperCodeTest)
    'code' => ['qr' => ['x' => 155, 'y' => 272, 'size' => 20], 'text' => ['x' => 12, 'y' => 283]],
];
