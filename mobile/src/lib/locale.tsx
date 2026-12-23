import { getLocales } from 'expo-localization';
import { LocaleProvider as RouterLocaleProvider } from 'expo-router';
import {
    createContext,
    use,
    useEffect,
    useState,
    type PropsWithChildren,
} from 'react';
import { Platform, View } from 'react-native';
import { connection } from '@/api/client';
import type { Locale } from '@/api/types';
import i18n from '@/i18n';
import { settings } from './storage';

type LocaleState = {
    locale: Locale;
    rtl: boolean;
    setLocale: (locale: Locale) => void;
};

const Context = createContext<LocaleState | null>(null);

function phoneLocale(): Locale {
    return getLocales()[0]?.languageCode === 'en' ? 'en' : 'ar';
}

/**
 * The language, and the direction that goes with it. The layout direction
 * is set on the app's own root view, not with I18nManager, so changing the
 * language turns the screen around at once with no restart. The native
 * side stays left-to-right (supportsRTL is off in app.config.ts): styles
 * must use start and end, never left and right.
 */
export function LocaleProvider({ children }: PropsWithChildren) {
    const [locale, setState] = useState<Locale | null>(null);

    const apply = (next: Locale) => {
        connection.locale = next;
        void i18n.changeLanguage(next);

        if (Platform.OS === 'web') {
            document.documentElement.dir = next === 'ar' ? 'rtl' : 'ltr';
            document.documentElement.lang = next;
        }

        setState(next);
    };

    useEffect(() => {
        void settings
            .get('locale')
            .then((saved) =>
                apply(saved === 'ar' || saved === 'en' ? saved : phoneLocale()),
            );
    }, []);

    if (!locale) {
        return null;
    }

    const rtl = locale === 'ar';
    const direction = rtl ? 'rtl' : 'ltr';

    return (
        <Context
            value={{
                locale,
                rtl,
                setLocale: (next) => {
                    apply(next);
                    void settings.set('locale', next);
                },
            }}
        >
            <RouterLocaleProvider direction={direction}>
                <Directed style={{ flex: 1 }}>{children}</Directed>
            </RouterLocaleProvider>
        </Context>
    );
}

export function useLocale(): LocaleState {
    const state = use(Context);

    if (!state) {
        throw new Error('useLocale needs a LocaleProvider');
    }

    return state;
}

/**
 * A view laid out in the language's direction. The root is one; so is
 * anything drawn outside it, such as a sheet.
 */
export function Directed({
    style,
    ...props
}: React.ComponentProps<typeof View>) {
    const direction = use(Context)?.rtl === false ? 'ltr' : 'rtl';
    // react-native-web reads the direction from "dir".
    const web = Platform.OS === 'web' ? { dir: direction } : {};

    return <View {...props} {...web} style={[{ direction }, style]} />;
}
