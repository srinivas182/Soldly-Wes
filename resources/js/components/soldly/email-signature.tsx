import { useState } from 'react';

/** Copy a signature as formatted HTML, so it pastes into Outlook or Gmail with its layout. */
async function copySignature(html: string): Promise<boolean> {
    try {
        if (typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
            await navigator.clipboard.write([
                new ClipboardItem({
                    'text/html': new Blob([html], { type: 'text/html' }),
                    'text/plain': new Blob([html.replace(/<[^>]+>/g, ' ')], { type: 'text/plain' }),
                }),
            ]);
            return true;
        }
        await navigator.clipboard.writeText(html);
        return true;
    } catch {
        return false;
    }
}

export function Signature({ name, html }: { name: string; html: string }) {
    const [copied, setCopied] = useState<'yes' | 'no' | null>(null);
    return (
        <div className="border-brand-line rounded-xl border p-4">
            <div className="mb-3 flex items-center justify-between gap-3">
                <p className="font-medium">{name}</p>
                <button
                    type="button"
                    className="border-brand-line min-h-11 rounded-full border px-4 text-sm font-medium"
                    onClick={async () => setCopied((await copySignature(html)) ? 'yes' : 'no')}
                >
                    Copy signature
                </button>
            </div>
            {/* Built on the server from escaped values (AgentBranding::signature). */}
            <div className="overflow-x-auto" dangerouslySetInnerHTML={{ __html: html }} />
            <p role="status" className="text-brand-muted mt-2 text-xs">
                {copied === 'yes' && 'Copied. Paste it into your email signature settings.'}
                {copied === 'no' && 'Your browser blocked copying. Select the signature above and copy it.'}
            </p>
        </div>
    );
}
