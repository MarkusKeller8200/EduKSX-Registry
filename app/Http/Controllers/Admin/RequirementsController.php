<?php

namespace App\Http\Controllers\Admin;

use App\Approvals\RealDataGate;
use App\Approvals\SchoolApprovals;
use App\Documents\OperatingContractDocument;
use App\Documents\PriorCheckDocument;
use App\Http\Controllers\Controller;
use App\Models\PriorCheck;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Vorgaben (#1070, AD123): was erfüllt sein muss, bevor die Registry Angaben zu Lernenden und Eltern annimmt. Fünf Schritte:
 * zwei Dokumente ausfüllen, drei Bestätigungen festhalten.
 */
class RequirementsController extends Controller
{
    public function __invoke(): Response
    {
        $contract = OperatingContractDocument::problems();
        $check = PriorCheckDocument::problems();
        $steps = [
            self::document('contract', 'Betriebsvertrag ausfüllen', '/admin/betriebsvertrag', count($contract['missing']) + count($contract['open']), OperatingContractDocument::contract()->exists),
            self::document('check', 'Vorabkontrolle ausfüllen', '/admin/vorabkontrolle', count($check['missing']) + count($check['open']), PriorCheck::current()->details !== null),
        ];
        foreach (SchoolApprovals::overview() as $row) {
            if (in_array($row['subject'], RealDataGate::REQUIRED, true)) {
                $steps[] = [
                    'key' => $row['subject'],
                    'label' => $row['label'],
                    'text' => $row['statement'],
                    'href' => '/admin/einstellungen/bestaetigungen#'.$row['subject'],
                    'state' => match (true) {
                        $row['state'] === 'confirmed' => 'done',
                        $row['state'] === 'outdated' => 'outdated',
                        default => 'open',
                    },
                    'missing' => 0,
                    'approval' => $row['state'] === 'confirmed' ? $row['approval'] : null,
                ];
            }
        }

        return Inertia::render('admin/vorgaben', [
            'steps' => $steps,
            'applies' => RealDataGate::applies(),
            'fulfilled' => RealDataGate::fulfilled(),
            'preparation' => [
                'ends_on' => RealDataGate::preparationEndsOn()->toDateString(),
                'days' => RealDataGate::PREPARATION_DAYS,
                'contract_signed' => SchoolApprovals::valid(SchoolApprovals::CONTRACT_SIGNED) !== null,
                'over' => RealDataGate::staffBlocked(),
            ],
        ]);
    }

    /** @return array{key: string, label: string, text: string, href: string, state: string, missing: int, approval: null} */
    private static function document(string $key, string $label, string $href, int $missing, bool $saved): array
    {
        return [
            'key' => $key, 'label' => $label, 'href' => $href, 'missing' => $missing, 'approval' => null, 'text' => '',
            'state' => match (true) {
                $saved && $missing === 0 => 'done',
                $saved => 'started',
                default => 'open',
            },
        ];
    }
}
