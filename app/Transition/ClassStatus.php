<?php

namespace App\Transition;

/** Stand einer 6. Klasse im Übertritt. */
enum ClassStatus: string
{
    case Pending = 'pending';
    case LinkSent = 'link_sent';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
}
