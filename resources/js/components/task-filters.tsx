import { NativeSelect, ToggleGroup } from '@eduksx/ui';
import type { useTaskList } from '@/hooks/use-task-list';

/** Sortierung und Filter der Aufgabenübersicht (#758) */
export function TaskFilters({
    list,
}: {
    list: ReturnType<typeof useTaskList>;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <ToggleGroup
                label="Aufgaben sortieren"
                value={list.order}
                onChange={list.setOrder}
                options={[
                    { value: 'deadline', label: 'Nach Frist' },
                    { value: 'process', label: 'Nach Ablauf' },
                ]}
            />
            <div className="w-full sm:w-72">
                <NativeSelect
                    aria-label="Nur Aufgaben einer Stelle zeigen"
                    value={list.office}
                    onChange={(e) => list.setOffice(e.target.value)}
                >
                    <option value="">Alle Zuständigen</option>
                    {list.offices.map((office) => (
                        <option key={office} value={office}>
                            {office}
                        </option>
                    ))}
                </NativeSelect>
            </div>
        </div>
    );
}
