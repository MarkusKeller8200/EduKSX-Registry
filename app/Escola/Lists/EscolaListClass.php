<?php

namespace App\Escola\Lists;

/** Klasse in der Escola einer Primarschule (#896), zur Auswahl vor dem Laden. */
final readonly class EscolaListClass
{
    /** @param  list<int>  $grades  Stufen der Klasse; mehrere = gemischte Klasse */
    public function __construct(
        public int $id,
        public string $name,
        public string $school,
        public string $teacher,
        public array $grades,
        public int $students,
    ) {}

    /** @return array{id: int, name: string, school: string, teacher: string, mixed: bool, students: int} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'school' => $this->school, 'teacher' => $this->teacher, 'mixed' => count($this->grades) > 1, 'students' => $this->students];
    }
}
