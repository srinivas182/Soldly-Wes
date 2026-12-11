/** "1 licence", "2 licences" (Sprint 20.3). Pass the plural when it is not just word + "s". */
export function plural(count: number, word: string, many?: string): string {
    return `${count} ${count === 1 ? word : (many ?? `${word}s`)}`;
}
