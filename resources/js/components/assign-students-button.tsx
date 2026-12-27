import { Button, DropdownMenu, buttonClasses } from '@eduksx/ui';
import type { ReviewClass, ReviewMunicipality } from '@/types/class-review';

/** «Kinder zuweisen» für eine Schulgemeinde: bei mehreren Klassen zuerst die Klasse wählen. */
export function AssignStudentsButton({
    municipality,
    onStudents,
}: {
    municipality: ReviewMunicipality;
    onStudents: (klass: ReviewClass, m: ReviewMunicipality) => void;
}) {
    const { classes, name } = municipality;

    return classes.length === 1 ? (
        <Button
            variant="outline"
            aria-label={`Kinder zuweisen, ${name}`}
            onClick={() => onStudents(classes[0], municipality)}
        >
            Kinder zuweisen
        </Button>
    ) : (
        <DropdownMenu
            label={`Klasse für die Kinder wählen, ${name}`}
            align="end"
            triggerClassName={buttonClasses({ variant: 'outline' })}
            trigger="Kinder zuweisen"
            items={classes.map((klass) => ({
                id: klass.id,
                label: `Klasse ${klass.name}, ${klass.school}`,
                onSelect: () => onStudents(klass, municipality),
            }))}
        />
    );
}
