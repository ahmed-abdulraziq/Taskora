import type { SVGAttributes } from 'react';

/**
 * The Taskora mark: three lines of decreasing length, like a task list.
 * Drawn with the current text color so it works on any background.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2.4}
            strokeLinecap="round"
            aria-hidden="true"
            xmlns="http://www.w3.org/2000/svg"
            {...props}
        >
            <path d="M4 7h16M4 12h10M4 17h6" />
        </svg>
    );
}
