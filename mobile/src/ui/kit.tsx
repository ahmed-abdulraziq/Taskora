import { Image } from 'expo-image';
import type { LucideIcon } from 'lucide-react-native';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react-native';
import { useState, type PropsWithChildren, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ActivityIndicator,
    KeyboardAvoidingView,
    Modal,
    Platform,
    Pressable,
    RefreshControl,
    ScrollView,
    StyleSheet,
    TextInput,
    View,
    type StyleProp,
    type TextInputProps,
    type ViewStyle,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Person } from '@/api/types';
import { initials } from '@/lib/format';
import { Directed, useLocale } from '@/lib/locale';
import { useErrorText } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { FONT, Text, useTextStart } from './text';

export { Text } from './text';

/** Enough of a useQuery for a screen to show how it stands. */
type Loadable = {
    isPending: boolean;
    isFetching: boolean;
    error: unknown;
    data: unknown;
    refetch: () => unknown;
};

/**
 * A scrolling page: pull down to refresh, a spinner the first time, and
 * the reason with a retry when there is nothing to show.
 */
export function Page({
    of,
    children,
    footer,
    contentStyle,
}: {
    of?: Loadable | Loadable[];
    children: ReactNode;
    footer?: ReactNode;
    contentStyle?: StyleProp<ViewStyle>;
}) {
    const { colors } = useTheme();
    const all = of ? [of].flat() : [];
    const [pulling, setPulling] = useState(false);
    const failed = all.find((q) => q.error && q.data === undefined);

    if (failed) {
        return (
            <Shell>
                <Failed error={failed.error} retry={failed.refetch} />
            </Shell>
        );
    }

    if (all.some((q) => q.isPending)) {
        return (
            <Shell>
                <Loading />
            </Shell>
        );
    }

    return (
        <Shell>
            <ScrollView
                contentContainerStyle={[styles.page, contentStyle]}
                keyboardShouldPersistTaps="handled"
                refreshControl={
                    all.length > 0 ? (
                        <RefreshControl
                            refreshing={pulling}
                            tintColor={colors.primary}
                            colors={[colors.primary]}
                            onRefresh={() => {
                                setPulling(true);
                                void Promise.all(
                                    all.map((q) => q.refetch()),
                                ).finally(() => setPulling(false));
                            }}
                        />
                    ) : undefined
                }
            >
                {children}
            </ScrollView>
            {footer}
        </Shell>
    );
}

/** The background of a page, which makes room for the keyboard. */
export function Shell({ children }: PropsWithChildren) {
    const { colors } = useTheme();

    return (
        <KeyboardAvoidingView
            behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
            keyboardVerticalOffset={Platform.OS === 'ios' ? 96 : 0}
            enabled={Platform.OS !== 'web'}
            style={{ flex: 1, backgroundColor: colors.surface }}
        >
            {children}
        </KeyboardAvoidingView>
    );
}

export function Loading() {
    const { colors } = useTheme();

    return (
        <View style={styles.middle}>
            <ActivityIndicator color={colors.primary} />
        </View>
    );
}

export function Failed({
    error,
    retry,
}: {
    error: unknown;
    retry: () => unknown;
}) {
    const { t } = useTranslation();
    const errorText = useErrorText();

    return (
        <View style={styles.middle}>
            <Text center color="muted">
                {errorText(error)}
            </Text>
            <Button
                label={t('mobile.retry')}
                kind="outline"
                onPress={() => void retry()}
            />
        </View>
    );
}

export function Empty({
    icon: Icon,
    text,
}: {
    icon: LucideIcon;
    text: string;
}) {
    const { colors } = useTheme();

    return (
        <View style={styles.empty}>
            <Icon size={28} color={colors.muted} strokeWidth={1.5} />
            <Text center color="muted" size="small">
                {text}
            </Text>
        </View>
    );
}

export function Card({
    children,
    style,
}: PropsWithChildren<{ style?: StyleProp<ViewStyle> }>) {
    const { colors } = useTheme();

    return (
        <View
            style={[
                styles.card,
                { backgroundColor: colors.card, borderColor: colors.border },
                style,
            ]}
        >
            {children}
        </View>
    );
}

/** A titled group of rows. */
export function Section({
    title,
    action,
    children,
}: PropsWithChildren<{ title?: string; action?: ReactNode }>) {
    return (
        <View style={{ gap: 8 }}>
            {(title || action) && (
                <View style={styles.sectionHead}>
                    <Text
                        size="small"
                        weight="semibold"
                        color="muted"
                        style={{ flex: 1 }}
                        accessibilityRole="header"
                    >
                        {title}
                    </Text>
                    {action}
                </View>
            )}
            {children}
        </View>
    );
}

/** Rows in one card, with a line between them. */
export function Rows({ children }: PropsWithChildren) {
    return <Card style={{ padding: 0, gap: 0 }}>{children}</Card>;
}

export function Row({
    icon: Icon,
    lead,
    title,
    detail,
    end,
    chevron,
    onPress,
    danger,
    first,
    lines = 2,
}: {
    icon?: LucideIcon;
    lead?: ReactNode;
    title: string;
    detail?: ReactNode;
    end?: ReactNode;
    chevron?: boolean;
    onPress?: () => void;
    danger?: boolean;
    first?: boolean;
    lines?: number;
}) {
    const { colors } = useTheme();
    const { rtl } = useLocale();
    const Chevron = rtl ? ChevronLeft : ChevronRight;

    return (
        <Pressable
            onPress={onPress}
            disabled={!onPress}
            accessibilityRole={onPress ? 'button' : undefined}
            style={({ pressed }) => [
                styles.row,
                !first && {
                    borderTopWidth: StyleSheet.hairlineWidth,
                    borderColor: colors.border,
                },
                pressed && { backgroundColor: colors.accent },
            ]}
        >
            {Icon && (
                <Icon size={20} color={danger ? colors.danger : colors.muted} />
            )}
            {lead}
            <View style={{ flex: 1, gap: 2 }}>
                <Text
                    weight="medium"
                    color={danger ? 'danger' : 'text'}
                    numberOfLines={lines}
                >
                    {title}
                </Text>
                {typeof detail === 'string' ? (
                    <Text size="small" color="muted" numberOfLines={2}>
                        {detail}
                    </Text>
                ) : (
                    detail
                )}
            </View>
            {end && <View style={styles.end}>{end}</View>}
            {chevron && <Chevron size={18} color={colors.muted} />}
        </Pressable>
    );
}

export function Button({
    label,
    onPress,
    kind = 'primary',
    icon: Icon,
    busy,
    disabled,
    style,
}: {
    label: string;
    onPress: () => void;
    kind?: 'primary' | 'outline' | 'danger' | 'ghost';
    icon?: LucideIcon;
    busy?: boolean;
    disabled?: boolean;
    style?: StyleProp<ViewStyle>;
}) {
    const { colors } = useTheme();
    const filled = kind === 'primary' || kind === 'danger';
    const color = filled
        ? kind === 'primary'
            ? 'onPrimary'
            : 'background'
        : kind === 'ghost'
          ? 'primary'
          : 'text';

    return (
        <Pressable
            onPress={onPress}
            disabled={busy || disabled}
            accessibilityRole="button"
            accessibilityState={{ busy, disabled }}
            style={({ pressed }) => [
                styles.button,
                {
                    backgroundColor:
                        kind === 'primary'
                            ? colors.primary
                            : kind === 'danger'
                              ? colors.danger
                              : kind === 'outline'
                                ? colors.card
                                : 'transparent',
                    borderColor:
                        kind === 'outline' ? colors.border : 'transparent',
                    opacity: disabled ? 0.45 : pressed ? 0.8 : 1,
                },
                style,
            ]}
        >
            {busy ? (
                <ActivityIndicator size="small" color={colors[color]} />
            ) : (
                Icon && <Icon size={18} color={colors[color]} />
            )}
            <Text weight="semibold" color={color}>
                {label}
            </Text>
        </Pressable>
    );
}

export function IconButton({
    icon: Icon,
    label,
    onPress,
    color = 'text',
    disabled,
    filled,
}: {
    icon: LucideIcon;
    label: string;
    onPress: () => void;
    color?: 'text' | 'primary' | 'muted' | 'danger';
    disabled?: boolean;
    filled?: boolean;
}) {
    const { colors } = useTheme();

    return (
        <Pressable
            onPress={onPress}
            disabled={disabled}
            hitSlop={6}
            accessibilityRole="button"
            accessibilityLabel={label}
            style={({ pressed }) => [
                styles.iconButton,
                filled && { backgroundColor: colors[color] },
                { opacity: disabled ? 0.4 : pressed ? 0.6 : 1 },
            ]}
        >
            <Icon size={20} color={filled ? colors.onPrimary : colors[color]} />
        </Pressable>
    );
}

export function Field({
    label,
    error,
    hint,
    style,
    ltr,
    ...props
}: TextInputProps & {
    label?: string;
    error?: string;
    hint?: string;
    /** Emails, addresses and codes read left to right in Arabic too. */
    ltr?: boolean;
}) {
    const { colors } = useTheme();
    const start = useTextStart();

    return (
        <View style={{ gap: 6 }}>
            {label && (
                <Text size="small" weight="medium">
                    {label}
                </Text>
            )}
            <TextInput
                accessibilityLabel={label}
                placeholderTextColor={colors.muted}
                {...props}
                style={[
                    styles.input,
                    start,
                    ltr && { textAlign: 'left', writingDirection: 'ltr' },
                    {
                        color: colors.text,
                        backgroundColor: colors.card,
                        borderColor: error ? colors.danger : colors.border,
                    },
                    props.multiline && {
                        minHeight: 96,
                        textAlignVertical: 'top',
                    },
                    style,
                ]}
            />
            {(error ?? hint) && (
                <Text size="small" color={error ? 'danger' : 'muted'}>
                    {error ?? hint}
                </Text>
            )}
        </View>
    );
}

/** A small coloured label: a status, a priority, a count. */
export function Badge({ color, label }: { color: string; label: string }) {
    const { named } = useTheme();
    const tone = named(color);

    return (
        <View style={[styles.badge, { backgroundColor: tone.soft }]}>
            <Text
                size="tiny"
                weight="medium"
                style={{ color: tone.text }}
                numberOfLines={1}
            >
                {label}
            </Text>
        </View>
    );
}

export function Count({ n }: { n: number }) {
    const { colors } = useTheme();

    if (n <= 0) {
        return null;
    }

    return (
        <View style={[styles.count, { backgroundColor: colors.primary }]}>
            <Text size="tiny" weight="semibold" color="onPrimary">
                {n > 99 ? '99+' : n}
            </Text>
        </View>
    );
}

export function Dot({ color, size = 10 }: { color: string; size?: number }) {
    const { named } = useTheme();

    return (
        <View
            style={{
                width: size,
                height: size,
                borderRadius: size / 2,
                backgroundColor: named(color).dot,
            }}
        />
    );
}

export function Avatar({
    person,
    size = 32,
}: {
    person: Pick<Person, 'name' | 'avatar_url'> | null;
    size?: number;
}) {
    const { colors } = useTheme();
    const shape = { width: size, height: size, borderRadius: size / 2 };

    if (person?.avatar_url) {
        return <Image source={person.avatar_url} style={shape} />;
    }

    return (
        <View
            style={[shape, styles.avatar, { backgroundColor: colors.accent }]}
        >
            <Text
                weight="semibold"
                color="onAccent"
                style={{ fontSize: size * 0.36, lineHeight: size * 0.6 }}
            >
                {initials(person?.name ?? '?')}
            </Text>
        </View>
    );
}

export function Progress({
    percent,
    color,
}: {
    percent: number;
    color: string;
}) {
    const { colors, named } = useTheme();

    return (
        <View
            style={[styles.track, { backgroundColor: colors.border }]}
            accessibilityRole="progressbar"
            accessibilityValue={{ min: 0, max: 100, now: percent }}
        >
            <View
                style={{
                    width: `${percent}%`,
                    height: '100%',
                    backgroundColor: named(color).dot,
                }}
            />
        </View>
    );
}

/** A few choices side by side, one of them on. */
export function Segments<T extends string>({
    value,
    options,
    onChange,
}: {
    value: T;
    options: { value: T; label: string }[];
    onChange: (value: T) => void;
}) {
    const { colors } = useTheme();

    return (
        <View
            style={[styles.segments, { backgroundColor: colors.border }]}
            accessibilityRole="tablist"
        >
            {options.map((option) => {
                const on = option.value === value;

                return (
                    <Pressable
                        key={option.value}
                        onPress={() => onChange(option.value)}
                        accessibilityRole="tab"
                        accessibilityState={{ selected: on }}
                        style={[
                            styles.segment,
                            on && { backgroundColor: colors.card },
                        ]}
                    >
                        <Text
                            size="small"
                            weight={on ? 'semibold' : 'regular'}
                            color={on ? 'text' : 'muted'}
                            center
                            numberOfLines={1}
                        >
                            {option.label}
                        </Text>
                    </Pressable>
                );
            })}
        </View>
    );
}

/** A panel from the bottom of the screen. */
export function Sheet({
    open,
    onClose,
    title,
    children,
}: PropsWithChildren<{
    open: boolean;
    onClose: () => void;
    title: string;
}>) {
    const { colors } = useTheme();
    const { t } = useTranslation();
    const insets = useSafeAreaInsets();

    return (
        <Modal
            visible={open}
            transparent
            animationType="slide"
            onRequestClose={onClose}
            statusBarTranslucent
            navigationBarTranslucent
        >
            <Directed style={styles.sheetRoom}>
                <Pressable
                    style={styles.backdrop}
                    onPress={onClose}
                    accessibilityLabel={t('common.close')}
                />
                <KeyboardAvoidingView
                    behavior="padding"
                    enabled={Platform.OS !== 'web'}
                >
                    <View
                        style={[
                            styles.sheet,
                            {
                                backgroundColor: colors.background,
                                paddingBottom: insets.bottom + 16,
                            },
                        ]}
                    >
                        <Text size="heading" style={{ paddingHorizontal: 16 }}>
                            {title}
                        </Text>
                        <ScrollView
                            style={{ maxHeight: 440 }}
                            contentContainerStyle={{ padding: 16, gap: 12 }}
                            keyboardShouldPersistTaps="handled"
                        >
                            {children}
                        </ScrollView>
                    </View>
                </KeyboardAvoidingView>
            </Directed>
        </Modal>
    );
}

export type Option<T> = {
    value: T;
    label: string;
    lead?: ReactNode;
    detail?: string;
};

/** Pick one from a list, in a sheet. */
export function Picker<T extends string | number | null>({
    open,
    onClose,
    title,
    options,
    value,
    onPick,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    options: Option<T>[];
    value?: T | T[];
    onPick: (value: T) => void;
}) {
    const { colors } = useTheme();
    const chosen = Array.isArray(value) ? value : [value];

    return (
        <Sheet open={open} onClose={onClose} title={title}>
            <Rows>
                {options.map((option, i) => (
                    <Row
                        key={String(option.value)}
                        first={i === 0}
                        lead={option.lead}
                        title={option.label}
                        detail={option.detail}
                        end={
                            chosen.includes(option.value) ? (
                                <Check size={18} color={colors.primary} />
                            ) : undefined
                        }
                        onPress={() => onPick(option.value)}
                    />
                ))}
            </Rows>
        </Sheet>
    );
}

/** A field that opens a Picker. */
export function Select({
    label,
    value,
    lead,
    onPress,
    error,
}: {
    label: string;
    value: string;
    lead?: ReactNode;
    onPress: () => void;
    error?: string;
}) {
    const { colors } = useTheme();

    return (
        <View style={{ gap: 6 }}>
            <Text size="small" weight="medium">
                {label}
            </Text>
            <Pressable
                onPress={onPress}
                accessibilityRole="button"
                accessibilityLabel={`${label}: ${value}`}
                style={[
                    styles.input,
                    styles.select,
                    {
                        backgroundColor: colors.card,
                        borderColor: error ? colors.danger : colors.border,
                    },
                ]}
            >
                {lead}
                <Text style={{ flex: 1 }} numberOfLines={1}>
                    {value}
                </Text>
            </Pressable>
            {error && (
                <Text size="small" color="danger">
                    {error}
                </Text>
            )}
        </View>
    );
}

const styles = StyleSheet.create({
    page: { padding: 16, gap: 20, paddingBottom: 32 },
    middle: {
        flex: 1,
        alignItems: 'center',
        justifyContent: 'center',
        gap: 16,
        padding: 32,
    },
    empty: { alignItems: 'center', gap: 10, paddingVertical: 32 },
    card: {
        borderRadius: 14,
        borderWidth: StyleSheet.hairlineWidth,
        padding: 14,
        gap: 10,
        overflow: 'hidden',
    },
    sectionHead: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    row: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        paddingHorizontal: 14,
        paddingVertical: 12,
        minHeight: 52,
    },
    end: { flexShrink: 0, maxWidth: '55%' },
    button: {
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'center',
        gap: 8,
        minHeight: 48,
        paddingHorizontal: 18,
        borderRadius: 12,
        borderWidth: 1,
    },
    iconButton: {
        width: 40,
        height: 40,
        borderRadius: 20,
        alignItems: 'center',
        justifyContent: 'center',
    },
    input: {
        minHeight: 48,
        borderWidth: 1,
        borderRadius: 12,
        paddingHorizontal: 14,
        paddingVertical: 10,
        fontFamily: FONT.regular,
        fontSize: 15,
    },
    select: { flexDirection: 'row', alignItems: 'center', gap: 10 },
    badge: {
        paddingHorizontal: 8,
        paddingVertical: 2,
        borderRadius: 999,
        alignSelf: 'flex-start',
    },
    count: {
        minWidth: 20,
        height: 20,
        borderRadius: 10,
        paddingHorizontal: 5,
        alignItems: 'center',
        justifyContent: 'center',
    },
    avatar: { alignItems: 'center', justifyContent: 'center' },
    track: { height: 6, borderRadius: 3, overflow: 'hidden' },
    segments: { flexDirection: 'row', borderRadius: 12, padding: 3 },
    segment: {
        flex: 1,
        paddingVertical: 8,
        paddingHorizontal: 6,
        borderRadius: 10,
    },
    sheetRoom: { flex: 1, justifyContent: 'flex-end' },
    backdrop: {
        ...StyleSheet.absoluteFill,
        backgroundColor: 'rgba(0,0,0,0.45)',
    },
    sheet: {
        borderTopStartRadius: 20,
        borderTopEndRadius: 20,
        paddingTop: 18,
    },
});
