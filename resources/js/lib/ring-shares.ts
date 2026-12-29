/** Anteile in Prozent mit einer Nachkommastelle; der grösste Teil gleicht die Rundung aus, damit es zusammen 100 % gibt. */
export function ringShares(values: number[]): string[] {
    const total = values.reduce((sum, v) => sum + v, 0);
    if (total === 0) {
        return values.map(() => '0 %');
    }
    const tenths = values.map((v) => Math.round((v / total) * 1000));
    tenths[values.indexOf(Math.max(...values))] +=
        1000 - tenths.reduce((sum, t) => sum + t, 0);

    return tenths.map(
        (t) => `${(t / 10).toFixed(t % 10 === 0 ? 0 : 1).replace('.', ',')} %`,
    );
}
