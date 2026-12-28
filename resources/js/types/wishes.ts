import type { Option, Wish } from '@/components/placement-wishes';
import type { CheckedWish } from '@/lib/wish-check';

/** Hinweis auf einen gegenseitigen, widersprüchlichen oder doppelten Wunsch (App\Transition\Process\WishRelations) */
export type WishRelation = {
    type: 'mutual' | 'conflict' | 'duplicate';
    text: string;
};

/** Wunsch auf der Seite «Zuteilungswünsche» (#704) */
export type WishEntry = Wish &
    CheckedWish & {
        student: string;
        class: string;
        relations: WishRelation[];
        /** false: wird nicht eingeteilt und zählt nicht zum Erfüllungsgrad */
        placeable: boolean;
    };

/** Einteilung eines Kindes in der Sekundarschule */
export type Placed = {
    house_id: string;
    class_id: string | null;
    label: string;
};

export type WishOptions = {
    kinds: Option[];
    houses: Option[];
    students: Option[];
    /** vorgesehene Klassenlehrpersonen der Sek-Klassen */
    teachers: string[];
    outcomes: Option[];
    /** Gründe eines Gesuchs (#746) */
    reasons: Option[];
    content_hint: string;
};

export type WishView = 'offen' | 'alle' | 'widersprueche';

/** Ansicht und Aktionen der Wunschliste, gleich für «Campus» und «Klassisch» */
export type WishList = {
    wishes: WishEntry[];
    shown: WishEntry[];
    view: WishView;
    setView: (view: WishView) => void;
    counts: Record<WishView, number>;
    search: string;
    setSearch: (search: string) => void;
    /** null: noch niemand eingeteilt oder ohne die Rechte der Klasseneinteilung */
    assignment: Record<string, Placed> | null;
    /** Ergebnis setzen und Grund lesen («Zuteilung lesen») */
    sensitive: boolean;
    create: () => void;
    edit: (wish: WishEntry) => void;
    decide: (wish: WishEntry) => void;
    remove: (wish: WishEntry) => void;
};
