<?php

/*
 * Formular «Übertritt Primarstufe – dreiteilige Sekundarschule», Vorderseite (Vorlage SJ 27/28 ohne Angaben einer Schule,
 * U26/U27). Koordinaten in Millimetern ab der linken oberen Ecke (A4), aus den Vektoren der Vorlage (Linien und Kästchen).
 * Prüfsumme der Vorlage: Test FormPdfTest; Felder und Werte: App\Transition\Form\FormPdf.
 */

return [
    'template' => 'resources/vorlagen/uebertrittsformular_sek.pdf',
    'sha256' => 'd3609db24ae1f12c2c15c0340ecfa4668dcc8705902996262a4d839d8367bc34',
    'page' => 1,
    'title' => 'Übertritt Primarstufe – dreiteilige Sekundarschule',
    'fields' => [
        // Kopf der Sekundarschule (Platzhalter, App\Support\RegistrySettings::school): Vorlage abdecken, Logo oder Name,
        // Kontaktstelle, Adresse, Telefon, E-Mail, Website; Schrift wie die Vorlage (Arial ≈ helvetica 7 pt)
        'header_blank' => ['type' => 'blank', 'x' => 14, 'y' => 4, 'w' => 182, 'h' => 20.3],
        'header_logo' => ['type' => 'image', 'x' => 90, 'y' => 5, 'w' => 100, 'h' => 9.7, 'align' => 'R'],
        'header_name' => ['type' => 'text', 'x' => 90, 'y' => 6.5, 'w' => 100, 'h' => 6, 'size' => 14, 'font' => 'helvetica', 'style' => 'B', 'align' => 'R'],
        'header_office' => ['type' => 'text', 'x' => 15, 'y' => 17.1, 'w' => 33, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        'header_street' => ['type' => 'text', 'x' => 15, 'y' => 20.1, 'w' => 33, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        'header_phone' => ['type' => 'text', 'x' => 49.8, 'y' => 17.1, 'w' => 38, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        'header_locality' => ['type' => 'text', 'x' => 49.8, 'y' => 20.1, 'w' => 38, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        'header_email' => ['type' => 'text', 'x' => 90.2, 'y' => 17.1, 'w' => 60, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        'header_website' => ['type' => 'text', 'x' => 90.2, 'y' => 20.1, 'w' => 60, 'h' => 2.9, 'size' => 7, 'font' => 'helvetica'],
        // Personalien (K1; K2 nur mit transition_students.read_personal, AHV nur mit read_ahv_sensitive)
        'family_name' => ['type' => 'text', 'x' => 39.4, 'y' => 45.5, 'w' => 60.2, 'h' => 4.2],
        'given_name' => ['type' => 'text', 'x' => 127.7, 'y' => 45.5, 'w' => 62.3, 'h' => 4.2],
        'born_on' => ['type' => 'text', 'x' => 39.4, 'y' => 50.1, 'w' => 60.2, 'h' => 4.2],
        'social_security_number' => ['type' => 'text', 'x' => 127.7, 'y' => 50.1, 'w' => 62.3, 'h' => 4.2],
        'nationality' => ['type' => 'text', 'x' => 39.4, 'y' => 55.4, 'w' => 60.2, 'h' => 4.2],
        'first_language' => ['type' => 'text', 'x' => 127.7, 'y' => 55.9, 'w' => 62.3, 'h' => 4.2],
        // Beschriftung der Zeile, wenn die Person weder als Vater noch als Mutter erfasst ist (#723)
        'father_label' => ['type' => 'cover', 'x' => 14.9, 'y' => 63.0, 'w' => 24.2, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'father_email_label' => ['type' => 'cover', 'x' => 103.7, 'y' => 62.8, 'w' => 24, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'father_mobile_label' => ['type' => 'cover', 'x' => 103.7, 'y' => 73.6, 'w' => 24, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'mother_label' => ['type' => 'cover', 'x' => 14.9, 'y' => 68.2, 'w' => 24.2, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'mother_email_label' => ['type' => 'cover', 'x' => 103.7, 'y' => 68.2, 'w' => 24, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'mother_mobile_label' => ['type' => 'cover', 'x' => 103.7, 'y' => 78.4, 'w' => 23.8, 'h' => 4.4, 'size' => 10, 'font' => 'helvetica'],
        'father' => ['type' => 'text', 'x' => 39.4, 'y' => 62.8, 'w' => 60.2, 'h' => 4.2],
        'father_email' => ['type' => 'text', 'x' => 127.9, 'y' => 62.6, 'w' => 62.1, 'h' => 4.2],
        'mother' => ['type' => 'text', 'x' => 39.4, 'y' => 68.1, 'w' => 60.2, 'h' => 4.2],
        'mother_email' => ['type' => 'text', 'x' => 128.1, 'y' => 67.8, 'w' => 61.9, 'h' => 4.2],
        'address' => ['type' => 'text', 'x' => 39.7, 'y' => 73.4, 'w' => 60, 'h' => 4.2],
        'father_mobile' => ['type' => 'text', 'x' => 128.1, 'y' => 73.1, 'w' => 61.9, 'h' => 4.2],
        'phone' => ['type' => 'text', 'x' => 39.7, 'y' => 78.3, 'w' => 60, 'h' => 4.2],
        'mother_mobile' => ['type' => 'text', 'x' => 127.6, 'y' => 78.1, 'w' => 62.4, 'h' => 4.2],
        // Zuteilungsentscheid 1
        'ze1_division_a' => ['type' => 'check', 'x' => 75, 'y' => 101.2, 'size' => 3],
        'ze1_division_b' => ['type' => 'check', 'x' => 95, 'y' => 101.2, 'size' => 3],
        'ze1_division_c' => ['type' => 'check', 'x' => 115, 'y' => 101.2, 'size' => 3],
        'gymnasium' => ['type' => 'check', 'x' => 75, 'y' => 106.9, 'size' => 3],
        'private_school' => ['type' => 'check', 'x' => 115, 'y' => 106.9, 'size' => 3],
        // Sportschule (#324, U67): kein Kästchen in der Vorlage, Text in der freien Spalte zwischen Gymnasium und Privatschule
        'sport_school' => ['type' => 'text', 'x' => 90, 'y' => 106.3, 'w' => 22, 'h' => 4.2],
        'ze1_place_date' => ['type' => 'text', 'x' => 40.2, 'y' => 119.1, 'w' => 47, 'h' => 4.2],
        'school_class_teachers' => ['type' => 'text', 'x' => 92.6, 'y' => 126.4, 'w' => 98.8, 'h' => 4.2],
        // Elterngespräch
        'conversation_on' => ['type' => 'text', 'x' => 94.8, 'y' => 142.3, 'w' => 34.2, 'h' => 4.2, 'align' => 'C'],
        'ze1_agreed' => ['type' => 'check', 'x' => 82.5, 'y' => 149.6, 'size' => 3],
        'ze1_disagreed' => ['type' => 'check', 'x' => 82.5, 'y' => 154, 'size' => 3],
        'conversation_place_date' => ['type' => 'text', 'x' => 40.3, 'y' => 168.4, 'w' => 32.3, 'h' => 4.2],
        // Elterngespräch bei Uneinigkeit
        'second_conversation_on' => ['type' => 'text', 'x' => 124, 'y' => 192.3, 'w' => 43.2, 'h' => 4.2, 'align' => 'C'],
        'second_conversation_place_date' => ['type' => 'text', 'x' => 40.3, 'y' => 209.4, 'w' => 36.5, 'h' => 4.2],
        // Zuteilungsentscheid 2
        'ze2_division_a' => ['type' => 'check', 'x' => 135, 'y' => 244, 'size' => 3],
        'ze2_division_b' => ['type' => 'check', 'x' => 155, 'y' => 244, 'size' => 3],
        'ze2_division_c' => ['type' => 'check', 'x' => 175, 'y' => 244, 'size' => 3],
        'ze2_place_date' => ['type' => 'text', 'x' => 40.4, 'y' => 248.9, 'w' => 37.4, 'h' => 4.2],
        'ze2_agreed' => ['type' => 'check', 'x' => 78, 'y' => 259, 'size' => 3],
        'ze2_disagreed' => ['type' => 'check', 'x' => 78, 'y' => 263.5, 'size' => 3],
        'ze2_parents_place_date' => ['type' => 'text', 'x' => 40.4, 'y' => 276.4, 'w' => 37.4, 'h' => 4.2],
        // «Angaben zu Stütz- und Fördermassnahmen / Nachteilsausgleich siehe Rückseite» (Auflage 210)
        'special_needs_hint' => ['type' => 'check', 'x' => 63, 'y' => 288.5, 'size' => 3],
    ],
    // Dokumentcode (#199): unten liegt kein Rand frei (Vorlage bis 291 mm beschrieben), darum QR 16 mm und Zeile
    // senkrecht im rechten Rand (frei ab x = 195 mm); QR mit Ruhezone ≥ 3 mm, nicht über Feldern (PaperCodeTest)
    'code' => ['qr' => ['x' => 189, 'y' => 135, 'size' => 16], 'text' => ['x' => 197.5, 'y' => 274, 'rotate' => 90]],
];
