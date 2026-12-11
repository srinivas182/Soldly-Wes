import { type SVGAttributes } from 'react';

/** SoldSolo's mark: a house with a gold tick, on the brand green (Sprint 19.2). Same artwork as /favicon.svg. */
export function BrandMark(props: SVGAttributes<SVGElement>) {
    return (
        <svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {...props}>
            <rect width="64" height="64" rx="15" fill="#1f5c4a" />
            <path
                d="M17 30.5 32 18l15 12.5V46a2 2 0 0 1-2 2h-8V37h-10v11h-8a2 2 0 0 1-2-2z"
                fill="none"
                stroke="#fff"
                strokeWidth="3.6"
                strokeLinejoin="round"
            />
            <circle cx="47" cy="18" r="9" fill="#c8a24a" />
            <path d="m42.8 18.2 2.9 2.9 5.4-5.6" fill="none" stroke="#fff" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}
