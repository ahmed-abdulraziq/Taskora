import {
    createContext,
    use,
    useEffect,
    useState,
    type PropsWithChildren,
} from 'react';
import { useColorScheme } from 'react-native';
import { settings } from './storage';

/** The web app's colours (resources/css/app.css), as hex. */
const light = {
    background: '#ffffff',
    surface: '#f7f7fa',
    card: '#ffffff',
    text: '#0a0a0a',
    muted: '#6b6b6b',
    border: '#e5e5e5',
    primary: '#4f39f6',
    onPrimary: '#ffffff',
    accent: '#eef2ff',
    onAccent: '#372aac',
    danger: '#c10007',
    dangerSoft: '#fef2f2',
    success: '#007a55',
};

export type Colors = typeof light;

const dark: Colors = {
    background: '#0a0a0a',
    surface: '#0a0a0a',
    card: '#171717',
    text: '#fafafa',
    muted: '#a1a1a1',
    border: '#2e2e2e',
    primary: '#7c86ff',
    onPrimary: '#0a0a0a',
    accent: '#1e1a4d',
    onAccent: '#c6d2ff',
    danger: '#ff6467',
    dangerSoft: '#2b1214',
    success: '#00d492',
};

/** Named colours people give projects, statuses and labels. */
const NAMED: Record<string, { light: string; dark: string; dot: string }> = {
    gray: { light: '#3f3f46', dark: '#d4d4d8', dot: '#9f9fa9' },
    red: { light: '#c10007', dark: '#ffa2a2', dot: '#fb2c36' },
    orange: { light: '#ca3500', dark: '#ffb86a', dot: '#ff6900' },
    amber: { light: '#973c00', dark: '#ffd230', dot: '#fe9a00' },
    green: { light: '#007a55', dark: '#5ee9b5', dot: '#00bc7d' },
    teal: { light: '#00786f', dark: '#46ecd5', dot: '#00bba7' },
    blue: { light: '#1447e6', dark: '#8ec5ff', dot: '#2b7fff' },
    indigo: { light: '#432dd7', dark: '#a3b3ff', dot: '#615fff' },
    purple: { light: '#8200db', dark: '#dab2ff', dot: '#ad46ff' },
    pink: { light: '#c6005c', dark: '#fda5d5', dot: '#f6339a' },
};

export type ThemeChoice = 'system' | 'light' | 'dark';

type ThemeState = {
    dark: boolean;
    colors: Colors;
    choice: ThemeChoice;
    setChoice: (choice: ThemeChoice) => void;
    /** A named colour as a dot, and as text on a soft background. */
    named: (name: string | null | undefined) => {
        dot: string;
        text: string;
        soft: string;
    };
};

const Context = createContext<ThemeState | null>(null);

export function AppThemeProvider({ children }: PropsWithChildren) {
    const system = useColorScheme();
    const [choice, setState] = useState<ThemeChoice>('system');

    useEffect(() => {
        void settings.get('theme').then((saved) => {
            if (saved === 'light' || saved === 'dark') {
                setState(saved);
            }
        });
    }, []);

    const isDark = choice === 'system' ? system === 'dark' : choice === 'dark';

    return (
        <Context
            value={{
                dark: isDark,
                colors: isDark ? dark : light,
                choice,
                setChoice: (next) => {
                    setState(next);
                    void settings.set('theme', next);
                },
                named: (name) => {
                    const color = NAMED[name ?? 'gray'] ?? NAMED.gray!;

                    return {
                        dot: color.dot,
                        text: isDark ? color.dark : color.light,
                        soft: `${color.dot}26`,
                    };
                },
            }}
        >
            {children}
        </Context>
    );
}

export function useTheme(): ThemeState {
    const theme = use(Context);

    if (!theme) {
        throw new Error('useTheme needs an AppThemeProvider');
    }

    return theme;
}
