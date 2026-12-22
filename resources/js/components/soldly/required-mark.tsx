/** A red * after a required field's label, read out as "(required)" (Sprint 53.2; shared from Sprint 54.1). */
export function Req() {
    return (
        <>
            <span aria-hidden="true" className="text-tone-red-fg ml-0.5">
                *
            </span>
            <span className="sr-only"> (required)</span>
        </>
    );
}
