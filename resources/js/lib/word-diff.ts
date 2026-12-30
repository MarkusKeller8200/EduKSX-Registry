export type DiffPart = { text: string; changed: boolean };

/** Ab so vielen Wortpaaren gilt der ganze Absatz als geändert. */
const MAX_PAIRS = 250_000;

const words = (text: string) => text.match(/\s+|[^\s]+/g) ?? [];

function join(parts: DiffPart[]): DiffPart[] {
    const joined: DiffPart[] = [];
    for (const part of parts) {
        const last = joined.at(-1);
        if (last?.changed === part.changed) {
            last.text += part.text;
        } else {
            joined.push({ ...part });
        }
    }

    return joined;
}

/** Zwei Fassungen eines Texts nach Wörtern (#961): je Fassung die Teile, die der anderen fehlen, sind `changed`. */
export function wordDiff(a: string, b: string): [DiffPart[], DiffPart[]] {
    const left = words(a);
    const right = words(b);
    if (left.length * right.length > MAX_PAIRS) {
        return [[{ text: a, changed: true }], [{ text: b, changed: true }]];
    }
    const common = Array.from({ length: left.length + 1 }, () =>
        Array.from({ length: right.length + 1 }, () => 0),
    );
    for (let i = left.length - 1; i >= 0; i--) {
        for (let j = right.length - 1; j >= 0; j--) {
            common[i][j] =
                left[i] === right[j]
                    ? common[i + 1][j + 1] + 1
                    : Math.max(common[i + 1][j], common[i][j + 1]);
        }
    }
    const result: [DiffPart[], DiffPart[]] = [[], []];
    let i = 0;
    let j = 0;
    while (i < left.length || j < right.length) {
        if (i < left.length && j < right.length && left[i] === right[j]) {
            result[0].push({ text: left[i++], changed: false });
            result[1].push({ text: right[j++], changed: false });
        } else if (
            j >= right.length ||
            (i < left.length && common[i + 1][j] >= common[i][j + 1])
        ) {
            result[0].push({ text: left[i++], changed: true });
        } else {
            result[1].push({ text: right[j++], changed: true });
        }
    }

    return [join(result[0]), join(result[1])];
}
