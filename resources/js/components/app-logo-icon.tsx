import { SVGAttributes } from 'react';

import { BrandMark } from '@/components/soldly/brand-mark';

/** SoldSolo's mark, used by the back-office shells. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return <BrandMark {...props} />;
}
