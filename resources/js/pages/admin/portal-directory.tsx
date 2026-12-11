import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface DirectoryPortal {
    key: string;
    name: string;
    website: string | null;
    group: string;
    connector: string;
    kinds: string[];
    states: string[];
    ready: boolean;
    default_on: boolean;
    is_active: boolean;
    ftp_host: string;
    ftp_directory: string;
}

const STATES = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT', 'NZ'];
const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';

function PortalForm({
    portal,
    groups,
    kinds,
    onDone,
}: {
    portal: DirectoryPortal | null;
    groups: Record<string, string>;
    kinds: string[];
    onDone?: () => void;
}) {
    const form = useForm({
        name: portal?.name ?? '',
        website: portal?.website ?? '',
        group: portal?.group ?? 'main',
        kinds: portal?.kinds ?? ['residential', 'rental', 'land', 'rural'],
        states: portal?.states ?? [],
        ready: portal?.ready ?? false,
        default_on: portal?.default_on ?? false,
        is_active: portal?.is_active ?? true,
        ftp_host: portal?.ftp_host ?? '',
        ftp_directory: portal?.ftp_directory ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const toggle = (list: string[], value: string) => (list.includes(value) ? list.filter((v) => v !== value) : [...list, value]);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onDone?.() };
        if (portal) {
            form.put(`/admin/portals/${portal.key}`, options);
        } else {
            form.post('/admin/portals', options);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-3" noValidate>
            <div className="grid gap-3 sm:grid-cols-3">
                <label className="text-sm font-medium">
                    Name
                    <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={errors.name} />
                </label>
                <label className="text-sm font-medium">
                    Website
                    <input className={field} type="url" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                    <InputError message={errors.website} />
                </label>
                <label className="text-sm font-medium">
                    Group
                    <select className={field} value={form.data.group} onChange={(e) => form.setData('group', e.target.value)}>
                        {Object.entries(groups).map(([k, label]) => (
                            <option key={k} value={k}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <fieldset>
                <legend className="text-sm font-medium">Takes these listings</legend>
                <div className="mt-1 flex flex-wrap gap-3">
                    {kinds.map((k) => (
                        <label key={k} className="flex items-center gap-1.5 text-sm capitalize">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.kinds.includes(k)}
                                onChange={() => form.setData('kinds', toggle(form.data.kinds, k))}
                            />{' '}
                            {k}
                        </label>
                    ))}
                </div>
                <InputError message={errors.kinds} />
            </fieldset>
            <fieldset>
                <legend className="text-sm font-medium">Only these states (none ticked: everywhere)</legend>
                <div className="mt-1 flex flex-wrap gap-3">
                    {STATES.map((st) => (
                        <label key={st} className="flex items-center gap-1.5 text-sm">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.states.includes(st)}
                                onChange={() => form.setData('states', toggle(form.data.states, st))}
                            />{' '}
                            {st}
                        </label>
                    ))}
                </div>
            </fieldset>
            {(portal === null || portal.connector === 'reaxml') && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm font-medium">
                        FTP server for uploads (if the portal uses FTP)
                        <input className={field} value={form.data.ftp_host} onChange={(e) => form.setData('ftp_host', e.target.value)} />
                        <InputError message={errors.ftp_host} />
                    </label>
                    <label className="text-sm font-medium">
                        FTP folder
                        <input className={field} value={form.data.ftp_directory} onChange={(e) => form.setData('ftp_directory', e.target.value)} />
                    </label>
                </div>
            )}
            <div className="flex flex-wrap gap-5 text-sm">
                <label className="flex items-center gap-1.5">
                    <input type="checkbox" className="size-4" checked={form.data.ready} onChange={(e) => form.setData('ready', e.target.checked)} />{' '}
                    Ready (the portal confirmed our feed)
                </label>
                <label className="flex items-center gap-1.5">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={form.data.default_on}
                        onChange={(e) => form.setData('default_on', e.target.checked)}
                    />{' '}
                    On by default for new listings
                </label>
                <label className="flex items-center gap-1.5">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={form.data.is_active}
                        onChange={(e) => form.setData('is_active', e.target.checked)}
                    />{' '}
                    Shown to agencies
                </label>
            </div>
            <button type="submit" disabled={form.processing} className={button}>
                {portal ? 'Save' : 'Add to the directory'}
            </button>
        </form>
    );
}

/** The portal directory for the SoldSolo team. */
export default function PortalDirectory({ portals, groups, kinds }: { portals: DirectoryPortal[]; groups: Record<string, string>; kinds: string[] }) {
    const { flash } = usePage<SharedData>().props;
    const [open, setOpen] = useState<string | null>(null);
    const ready = portals.filter((p) => p.ready).length;

    return (
        <BackOfficeShell area="admin" title="Portal directory">
            <PageHeader
                title="Portal directory"
                description={`${portals.length} destinations, ${ready} confirmed. Mark a portal ready once it confirms SoldSolo's feed.`}
                actions={
                    <>
                        <a href="/admin/storefront/portals" className="text-brand-green font-medium underline">
                            Portals for SoldSolo's storefront
                        </a>
                        <a href="/admin/conveyancers" className="text-brand-green font-medium underline">
                            Conveyancer directory
                        </a>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <SectionCard title="Add a portal">
                <PortalForm portal={null} groups={groups} kinds={kinds} />
            </SectionCard>
            <ul className="mt-6 divide-y rounded-2xl border bg-white">
                {portals.map((portal) => (
                    <li key={portal.key} className="p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-semibold">
                                {portal.name}{' '}
                                <span className="text-brand-muted text-xs font-normal">
                                    {groups[portal.group]} · {portal.ready ? 'ready' : 'not confirmed'}
                                    {portal.default_on ? ' · on by default' : ''}
                                    {portal.is_active ? '' : ' · hidden'}
                                </span>
                            </p>
                            <button
                                type="button"
                                className="text-sm font-medium underline"
                                aria-expanded={open === portal.key}
                                onClick={() => setOpen(open === portal.key ? null : portal.key)}
                            >
                                {open === portal.key ? 'Close' : 'Edit'}
                                <span className="sr-only"> {portal.name}</span>
                            </button>
                        </div>
                        {open === portal.key && (
                            <div className="mt-3">
                                <PortalForm portal={portal} groups={groups} kinds={kinds} onDone={() => setOpen(null)} />
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </BackOfficeShell>
    );
}
