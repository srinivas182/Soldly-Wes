/** socialrealestate.ai as a separate partner business (Sprint 43.1), from the shared page props. */
import { usePage } from '@inertiajs/react';

import { type SharedData, type SrePartnerInfo } from '@/types';

export const SRE_DEFAULT: SrePartnerInfo = {
    name: 'socialrealestate.ai',
    website: 'https://socialrealestate.ai',
    legalName: null,
    abn: null,
    supportEmail: null,
    logo: null,
    disclosure: 'socialrealestate.ai is a separate business.',
};

export function useSrePartner(): SrePartnerInfo {
    try {
        // eslint-disable-next-line react-hooks/rules-of-hooks -- components outside Inertia (tests, widgets) fall back
        return usePage<SharedData>().props.srePartner ?? SRE_DEFAULT;
    } catch {
        return SRE_DEFAULT;
    }
}
