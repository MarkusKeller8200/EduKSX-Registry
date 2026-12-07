<?php

namespace App\Signature;

/** Unterschriftsfeld in Millimetern ab der linken oberen Ecke der A4-Seite (wie App\Transition\Form\FormPdf). */
final readonly class SignaturePosition
{
    public function __construct(
        public int $page,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
    ) {}
}
