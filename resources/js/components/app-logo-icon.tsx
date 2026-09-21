import type { SVGAttributes } from 'react';

/**
 * The Lumix mark: an "L" with a small spark of light. The "L" takes the
 * current text colour so it works on any background; the spark is always amber.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path d="M9 5h5v17h9v5H9z" fill="currentColor" />
            <circle cx="22.5" cy="9.5" r="3.5" fill="#F59E0B" />
        </svg>
    );
}
