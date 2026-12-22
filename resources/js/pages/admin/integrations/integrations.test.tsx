import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { get: vi.fn() },
        usePage: () => ({
            url: '/admin/integrations',
            props: {
                auth: { user: { name: 'Srini', email: 'srini@mcs.example' }, isSuperAdmin: true },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            let transform = (d: T) => d;
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                transform: (fn: (d: T) => T) => {
                    transform = fn;
                },
                put: (url: string) => put(url, transform(data)),
                post: (url: string) => post(url, data),
                processing: false,
                errors: {},
            };
        },
    };
});

import Integrations from './index';
import IntegrationShow, { type IntegrationDetail } from './show';

const ai: IntegrationDetail = {
    key: 'ai',
    name: 'AI: writer, buyer assistant and copilot',
    summary: 'Writes listings.',
    link: 'https://console.aws.amazon.com/bedrock',
    steps: ['Sign in to AWS.', 'Request model access.'],
    tips: ['Bedrock keeps data in Australia.'],
    switch: 'driver',
    test_input: null,
    status: 'connected',
    fields: [
        {
            name: 'driver',
            label: 'Provider',
            type: 'select',
            secret: false,
            help: null,
            options: { bedrock: 'Amazon Bedrock', anthropic: 'Claude API', none: 'Off' },
            show_when: null,
            source: 'page',
            value: 'bedrock',
            masked: null,
        },
        {
            name: 'bedrock_secret',
            label: 'AWS secret access key',
            type: 'password',
            secret: true,
            help: null,
            options: null,
            show_when: { driver: ['bedrock'] },
            source: 'page',
            value: null,
            masked: '•••• 9z9z',
        },
        {
            name: 'anthropic_key',
            label: 'Claude API key',
            type: 'password',
            secret: true,
            help: null,
            options: null,
            show_when: { driver: ['anthropic'] },
            source: null,
            value: null,
            masked: null,
        },
    ],
    updated_at: '2026-12-12T07:00:00Z',
    updated_by: 'Srini',
    test: { at: '2026-12-12T07:01:00Z', ok: true, message: 'Connected to Amazon Bedrock.' },
};

describe('Integrations (Sprint 28.1)', () => {
    it('lists each integration with its status', () => {
        render(
            <Integrations
                groups={{ ai: 'AI', messages: 'Email and text messages' }}
                integrations={[
                    { key: 'ai', name: 'AI: writer', group: 'ai', summary: 'Writes listings.', status: 'connected', tested_at: null },
                    { key: 'email', name: 'Email sending', group: 'messages', summary: 'Every email.', status: 'failed', tested_at: null },
                ]}
            />,
        );

        expect(screen.getByRole('link', { name: /AI: writer/ })).toHaveAttribute('href', '/admin/integrations/ai');
        expect(screen.getByText('Connected')).toBeInTheDocument();
        expect(screen.getByText('Last test failed')).toBeInTheDocument();
    });

    it('shows the steps, masks secrets, shows only the chosen provider and saves', () => {
        render(<IntegrationShow integration={ai} canEdit />);

        expect(screen.getByText('Request model access.')).toBeInTheDocument();
        expect(screen.getByLabelText('AWS secret access key')).toHaveValue('');
        expect(screen.getByLabelText('AWS secret access key')).toHaveAttribute('placeholder', 'Set (•••• 9z9z). Type to replace it.');
        expect(screen.queryByLabelText('Claude API key')).not.toBeInTheDocument();
        expect(screen.getByText(/Connected to Amazon Bedrock/)).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('Provider'), { target: { value: 'anthropic' } });
        expect(screen.getByLabelText('Claude API key')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Claude API key'), { target: { value: 'sk-ant-1' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));
        expect(put).toHaveBeenCalledWith(
            '/admin/integrations/ai',
            expect.objectContaining({ driver: 'anthropic', anthropic_key: 'sk-ant-1', clear: [] }),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Test connection' }));
        expect(post).toHaveBeenCalledWith('/admin/integrations/ai/test', {});
    });

    it('shows the key box for the choice shown when the server value is not one of the choices (Sprint 54.1)', () => {
        const fromServer = { ...ai, fields: ai.fields.map((f) => (f.name === 'driver' ? { ...f, value: 'demo', source: 'server' as const } : f)) };
        render(<IntegrationShow integration={fromServer} canEdit />);
        expect(screen.getByLabelText('Provider')).toHaveValue('bedrock');
        expect(screen.getByLabelText('AWS secret access key')).toBeInTheDocument();
    });

    it('is read-only for support staff', () => {
        render(<IntegrationShow integration={ai} canEdit={false} />);

        expect(screen.getByLabelText('Provider')).toBeDisabled();
        expect(screen.queryByRole('button', { name: 'Save' })).not.toBeInTheDocument();
        expect(screen.getByText('Only a super admin can change these.')).toBeInTheDocument();
    });

    it('shows server-only settings read-only and says when there is no test (Sprint 28.2)', () => {
        render(
            <IntegrationShow
                integration={{
                    ...ai,
                    key: 'backups',
                    name: 'Off-site backups',
                    has_test: false,
                    test: null,
                    fields: [
                        {
                            name: 'bucket',
                            label: 'Backup bucket',
                            type: 'text',
                            secret: false,
                            help: null,
                            readonly: true,
                            options: null,
                            show_when: null,
                            source: 'server',
                            value: 'soldsolo-backups',
                            masked: null,
                        },
                    ],
                }}
                canEdit
            />,
        );

        expect(screen.getByLabelText('Backup bucket')).toBeDisabled();
        expect(screen.getByText(/It can only be changed there/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Save' })).not.toBeInTheDocument();
        expect(screen.getByText(/no automatic test/)).toBeInTheDocument();
    });
});
