/** Offener Umschlag mit zwei Sprechblasen für «Keine offenen Rückmeldungen» (#658). Schmuck, Farben aus dem Stil. */
export function ParentMessagesPicture({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 320 200"
            aria-hidden
            className={className}
            fill="none"
            stroke="currentColor"
            strokeWidth="4"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <path
                d="M40 178C8 156 4 108 24 74S78 22 116 28s52 6 84-4 66 6 74 40 4 38 20 62-4 54-48 52H86c-20 0-34 6-46 0z"
                fill="currentColor"
                stroke="none"
                opacity="0.13"
            />
            <path d="M160 8v15M136 12l9 13M184 12l-9 13" />
            {/* Sprechblasen */}
            <path d="M128 92c-3 0-6 0-9-1-19-2-33-12-33-25 0-14 17-25 37-25s37 11 37 25c0 9-6 16-16 21l2 14z" />
            <path d="M192 92c3 0 6 0 9-1 19-2 33-12 33-25 0-14-17-25-37-25s-37 11-37 25c0 9 6 16 16 21l-2 14z" />
            <path
                d="M108 66h.01M123 66h.01M138 66h.01M182 66h.01M197 66h.01M212 66h.01"
                strokeWidth="6.5"
            />
            {/* Umschlag */}
            <path
                d="M98 118v58a8 8 0 0 0 8 8h108a8 8 0 0 0 8-8v-58"
                className="fill-card"
            />
            <path
                d="M98 118l54-31a16 16 0 0 1 16 0l54 31-62 38z"
                className="fill-card"
            />
            <circle cx="160" cy="150" r="20" className="fill-card" />
            <path d="M151 150l6 7 12-13" />
        </svg>
    );
}
