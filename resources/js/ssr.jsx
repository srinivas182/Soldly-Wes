/* prettier-ignore */
import {
createInertiaApp
} from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import ReactDOMServer from 'react-dom/server';
import { route } from 'ziggy-js';

import { DemoBanner } from './components/soldly/demo-banner';
import { pageTitle } from './lib/page-title';

createServer((page) =>
    createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => pageTitle(title),
        resolve: (name) => {
            const pages = import.meta.glob(['./pages/**/*.tsx', '!./pages/**/*.test.tsx'], {
                eager: true,
            });
            return pages[`./pages/${name}.tsx`];
        },
        // prettier-ignore
        setup: ({ App, props }) => {
            // Pages call the global route() helper; on the server it needs the shared route list.
            global.route = (name, params, absolute) =>
                route(name, params, absolute, { ...page.props.ziggy, location: new URL(page.props.ziggy.location) });

            return (
                <App {...props}>
                    {({ Component, props: pageProps, key }) => (
                        <>
                            <DemoBanner demo={pageProps.demo} />
                            <Component key={key} {...pageProps} />
                        </>
                    )}
                </App>
            );
        },
    }),
);
