/** Anzahl Lernende in der Klasseneinteilung (#754): «1 Lernende:r» bzw. «3 Lernende» */
export const learners = (count: number): string =>
    count === 1 ? '1 Lernende:r' : `${count} Lernende`;

/** Dativ: «von 1 Lernenden», «bei 3 Lernenden» */
export const ofLearners = (count: number): string => `${count} Lernenden`;
