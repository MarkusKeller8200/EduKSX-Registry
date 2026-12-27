/** Ordner mit Klassenliste und Papierflieger für eine Klasse ohne Kinder (#634); Farben aus dem gewählten Stil. */
export function EmptyClassPicture() {
    return (
        <svg
            viewBox="0 0 440 210"
            aria-hidden
            className="h-auto w-full max-w-md text-primary-mark"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.5"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <g fill="currentColor" stroke="none" opacity="0.12">
                <ellipse cx="215" cy="190" rx="190" ry="14" />
                <path d="M46 184c-8-16 8-28 20-22 6-18 32-16 34 2 16-4 24 10 16 20z" />
                <path d="M322 184c-8-18 10-30 22-24 8-20 38-16 38 4 16-4 24 10 14 20z" />
            </g>
            <g className="fill-card">
                <path d="M120 188V92q0-10 10-10h34l12 14h112q10 0 10 10v82z" />
                <rect x="140" y="22" width="126" height="130" rx="9" />
                <path d="M112 118h188q9 0 8 9l-7 52q-1 9-11 9H122q-10 0-11-9l-7-52q-1-9 8-9z" />
            </g>
            <g opacity="0.55">
                <circle cx="164" cy="48" r="6" />
                <path d="M154 66q10-14 20 0M190 48h54M190 60h36" />
                <circle cx="164" cy="86" r="6" />
                <path d="M154 104q10-14 20 0M190 86h54M190 98h36" />
            </g>
            <path d="M84 48l14 13M106 24l8 18M74 78l18 4" />
            <path d="M372 28l46-20-24 46-8-18zM386 36l32-28" />
            <path
                d="M316 100c40 14 66-4 52-22-10-12-30 2-18 18 10 12 28-4 32-34"
                strokeDasharray="2 8"
                opacity="0.55"
            />
        </svg>
    );
}
