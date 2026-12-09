import { useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { SimplePage } from '@/components/soldly/simple-page';

type Props = { token: string; order: { piece: string; quantity: number; area: string; status: string; file: string | null; proof: number } };

/** The letterbox partner's job page (Sprint 12.5): print file, then proof of delivery. */
export default function LetterboxJob({ token, order }: Props) {
    const form = useForm<{ status: string; photos: File[] }>({ status: 'delivered', photos: [] });

    return (
        <SimplePage title="Letterbox job">
            <h1 className="text-2xl font-bold">Letterbox job</h1>
            <FlashStatus />
            <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt className="font-medium">Piece</dt>
                <dd>{order.piece}</dd>
                <dt className="font-medium">Quantity</dt>
                <dd>{order.quantity.toLocaleString()}</dd>
                <dt className="font-medium">Area</dt>
                <dd>{order.area}</dd>
                <dt className="font-medium">Status</dt>
                <dd>
                    {order.status === 'delivered' ? `Delivered (${order.proof} photos)` : order.status === 'printing' ? 'Printing' : 'Ready to print'}
                </dd>
            </dl>
            {order.file && (
                <a
                    href={order.file}
                    className="bg-brand-ink mt-4 inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                >
                    Download the print file (PDF with bleed)
                </a>
            )}
            {order.status !== 'delivered' && (
                <form
                    className="mt-6 space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/letterbox/${token}`, { forceFormData: true });
                    }}
                >
                    <fieldset className="text-sm">
                        <legend className="font-medium">Update</legend>
                        <label className="mt-1 flex items-center gap-2">
                            <input
                                type="radio"
                                name="status"
                                checked={form.data.status === 'printing'}
                                onChange={() => form.setData('status', 'printing')}
                            />
                            Printing now
                        </label>
                        <label className="mt-1 flex items-center gap-2">
                            <input
                                type="radio"
                                name="status"
                                checked={form.data.status === 'delivered'}
                                onChange={() => form.setData('status', 'delivered')}
                            />
                            Delivered
                        </label>
                    </fieldset>
                    {form.data.status === 'delivered' && (
                        <label className="block text-sm font-medium">
                            Photos of the drop (JPEG, up to 10)
                            <input
                                type="file"
                                accept="image/jpeg"
                                multiple
                                className="mt-1 block text-sm"
                                onChange={(e) => form.setData('photos', Array.from(e.target.files ?? []))}
                            />
                            {form.errors.photos && <span className="text-tone-red-fg block text-xs">{form.errors.photos}</span>}
                        </label>
                    )}
                    <button
                        type="submit"
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                        disabled={form.processing}
                    >
                        Send update
                    </button>
                </form>
            )}
        </SimplePage>
    );
}
