import type { Locale } from '@/api/types';

/**
 * Hermes, the engine on phones, has dates and numbers but may lack plural
 * rules (i18next needs them) and "today"/"yesterday" (the chat's day
 * headings). These cover the app's two languages, and step aside where the
 * engine has the real thing.
 */
export type Plural = 'zero' | 'one' | 'two' | 'few' | 'many' | 'other';

const CATEGORIES: Record<Locale, Plural[]> = {
    ar: ['zero', 'one', 'two', 'few', 'many', 'other'],
    en: ['one', 'other'],
};

const DAYS: Record<Locale, { today: string; yesterday: string }> = {
    ar: { today: 'اليوم', yesterday: 'أمس' },
    en: { today: 'today', yesterday: 'yesterday' },
};

const languageOf = (tag?: string | string[]): Locale =>
    String(tag).startsWith('ar') ? 'ar' : 'en';

/** The Unicode plural rules (CLDR) for Arabic and English. */
export class PluralRules {
    private readonly language: Locale;

    constructor(tag?: string | string[]) {
        this.language = languageOf(tag);
    }

    select(n: number): Plural {
        if (this.language === 'en') {
            return n === 1 ? 'one' : 'other';
        }

        if (n === 0 || n === 1 || n === 2) {
            return CATEGORIES.ar[n] ?? 'other';
        }

        const rest = n % 100;

        if (!Number.isInteger(n) || rest < 3) {
            return 'other';
        }

        return rest <= 10 ? 'few' : 'many';
    }

    resolvedOptions() {
        return { pluralCategories: CATEGORIES[this.language] };
    }
}

/** Only what the app says: today and yesterday. */
export class RelativeDays {
    private readonly language: Locale;

    constructor(tag?: string | string[]) {
        this.language = languageOf(tag);
    }

    format(days: number): string {
        const words = DAYS[this.language];

        return days === 0 ? words.today : words.yesterday;
    }
}

const intl = Intl as unknown as Record<string, unknown>;
intl.PluralRules ??= PluralRules;
intl.RelativeTimeFormat ??= RelativeDays;
