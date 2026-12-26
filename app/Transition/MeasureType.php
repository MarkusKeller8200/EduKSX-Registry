<?php

namespace App\Transition;

/** Sonderpädagogische Massnahme der 6. Klasse (Rückseite Formular der Sekundarschule, K4). Gespeichert verschlüsselt. */
enum MeasureType: string
{
    case SpeechTherapy = 'speech_therapy';
    case Psychotherapy = 'psychotherapy';
    case PsychomotorTherapy = 'psychomotor_therapy';
    case OtherTherapy = 'other_therapy';
    case IfMathematics = 'if_mathematics';
    case IfGerman = 'if_german';
    case IfOtherSubject = 'if_other_subject';
    case IndividualLearningGoals = 'individual_learning_goals';
    case Daz = 'daz';
    case IntegratedSpecialSchooling = 'integrated_special_schooling';

    public function label(): string
    {
        return match ($this) {
            self::SpeechTherapy => 'Logopädie',
            self::Psychotherapy => 'Psychotherapie',
            self::PsychomotorTherapy => 'Psychomotorik',
            self::OtherTherapy => 'Andere Therapie',
            self::IfMathematics => 'Integrative Förderung Mathematik',
            self::IfGerman => 'Integrative Förderung Deutsch',
            self::IfOtherSubject => 'Integrative Förderung anderes Fach',
            self::IndividualLearningGoals => 'Individuelle Lernziele (ILZ)',
            self::Daz => 'Deutsch als Zweitsprache (DaZ)',
            self::IntegratedSpecialSchooling => 'Integrierte Sonderschulung',
        };
    }
}
