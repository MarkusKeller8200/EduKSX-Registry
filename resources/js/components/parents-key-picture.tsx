/** Zwei Eltern mit einem Schlüssel für «Noch keine Elternzugänge» (#635). Schmuck, Farben aus dem gewählten Stil. */
export function ParentsKeyPicture({ className }: { className?: string }) {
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
                d="M52 178C12 160 6 104 28 68S88 14 122 24s50 14 84 2 74 6 82 42 2 42 14 66-10 48-52 48H92c-18 0-28 1-40-4z"
                fill="currentColor"
                stroke="none"
                opacity="0.13"
            />
            <path d="M160 6v14M136 12l7 11M184 12l-7 11" />
            {/* Person links, längeres Haar */}
            <path d="M112 44c-24 0-32 18-33 38-1 14-4 20-9 27 8 7 20 8 28 6M112 44c24 0 32 18 33 38 1 14 4 20 9 27-8 7-20 8-28 6" />
            <path d="M90 78c14-2 25-8 31-17 4 9 8 14 13 17v8c0 15-10 26-22 26S90 101 90 86z" />
            <path d="M102 111v10c-22 6-40 14-40 42v9M122 111v10l14 5" />
            {/* Person rechts, kurzes Haar */}
            <path d="M184 76c-6-22 6-36 24-36 8 0 11 3 14 5 11 2 14 14 10 31" />
            <path d="M186 68c12 1 24-2 32-8 3 5 7 8 12 9v14c0 16-10 27-22 27s-22-11-22-27z" />
            <path d="M198 108v11l-12 5M218 108v11c24 6 42 14 42 44v9" />
            {/* Schlüssel */}
            <circle cx="172" cy="142" r="20" />
            <circle cx="178" cy="136" r="4.5" />
            <path d="M157 155l-28 27v10h13v-9h9v-9h9l8-8" />
        </svg>
    );
}
