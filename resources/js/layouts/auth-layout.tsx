import AuthBrandLayout, { type AuthPanel } from '@/layouts/auth/auth-brand-layout';

/** Every sign-in and account page uses the branded split layout (Sprint 19.3). */
export default function AuthLayout({
    children,
    title,
    description,
    panel,
}: {
    children: React.ReactNode;
    title: string;
    description?: string;
    panel?: AuthPanel;
}) {
    return (
        <AuthBrandLayout title={title} description={description} panel={panel}>
            {children}
        </AuthBrandLayout>
    );
}
