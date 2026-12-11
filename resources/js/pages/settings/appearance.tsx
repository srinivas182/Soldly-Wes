import AppearanceTabs from '@/components/appearance-tabs';
import HeadingSmall from '@/components/heading-small';

import SettingsLayout from '@/layouts/settings/layout';

export default function Appearance() {
    return (
        <SettingsLayout title="Appearance">
            <div className="space-y-6">
                <HeadingSmall title="Appearance" description="Light, dark, or the same as your device." />
                <AppearanceTabs />
            </div>
        </SettingsLayout>
    );
}
