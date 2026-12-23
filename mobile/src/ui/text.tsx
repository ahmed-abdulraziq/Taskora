import { Platform, Text as Native, type TextProps } from 'react-native';
import { useLocale } from '@/lib/locale';
import { useTheme, type Colors } from '@/lib/theme';

export const FONT = {
    regular: 'IBMPlexSansArabic_400Regular',
    medium: 'IBMPlexSansArabic_500Medium',
    semibold: 'IBMPlexSansArabic_600SemiBold',
    bold: 'IBMPlexSansArabic_700Bold',
} as const;

const SIZE = {
    title: { fontSize: 24, lineHeight: 36 },
    heading: { fontSize: 17, lineHeight: 26 },
    body: { fontSize: 15, lineHeight: 24 },
    small: { fontSize: 13, lineHeight: 20 },
    tiny: { fontSize: 11, lineHeight: 16 },
} as const;

type Props = TextProps & {
    size?: keyof typeof SIZE;
    weight?: keyof typeof FONT;
    color?: keyof Colors;
    center?: boolean;
    /** Digits that change every second keep their width. */
    tabular?: boolean;
};

/** Text that starts on the reader's side, whatever language it is in. */
export function useTextStart() {
    const { rtl } = useLocale();

    return {
        textAlign: rtl ? 'right' : 'left',
        writingDirection: rtl ? 'rtl' : 'ltr',
    } as const;
}

export function Text({
    size = 'body',
    weight = size === 'title' || size === 'heading' ? 'semibold' : 'regular',
    color = 'text',
    center,
    tabular,
    style,
    ...props
}: Props) {
    const { colors } = useTheme();
    const start = useTextStart();

    return (
        <Native
            {...props}
            style={[
                SIZE[size],
                start,
                { fontFamily: FONT[weight], color: colors[color] },
                center && { textAlign: 'center' },
                tabular && { fontVariant: ['tabular-nums'] },
                Platform.OS === 'android' && { includeFontPadding: false },
                style,
            ]}
        />
    );
}
