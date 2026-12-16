import { router } from '@inertiajs/react';

export interface PackageJobsData {
    package: string;
    level: string;
    jobs: { key: string; label: string; done: boolean }[];
}

/**
 * Sprint 15C.3: on a listing, what its package promises the seller, ticked off by the agent as each
 * job is done. Sellers see the promise on the package card; this is the agency's own tracking.
 */
export function PackageJobsChecklist({ data, base }: { data: PackageJobsData; base: string }) {
    if (data.jobs.length === 0) {
        return (
            <div className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4 text-sm">
                <p className="font-semibold">
                    {data.package} · {data.level}
                </p>
                <p className="text-brand-muted mt-1">The seller runs the inspections and talks to buyers.</p>
            </div>
        );
    }
    const done = data.jobs.filter((j) => j.done).length;
    return (
        <section aria-labelledby="package-jobs" className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4">
            <h2 id="package-jobs" className="text-sm font-semibold">
                {data.package} · {data.level}: {done} of {data.jobs.length} done
            </h2>
            <ul className="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-2">
                {data.jobs.map((j) => (
                    <li key={j.key}>
                        <label className="flex min-h-10 items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={j.done}
                                onChange={(e) => router.put(`${base}/package-jobs`, { job: j.key, done: e.target.checked }, { preserveScroll: true })}
                            />
                            <span className={j.done ? 'text-brand-muted line-through' : ''}>{j.label}</span>
                        </label>
                    </li>
                ))}
            </ul>
        </section>
    );
}
