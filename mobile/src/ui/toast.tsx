import {
    createContext,
    use,
    useCallback,
    useEffect,
    useState,
    type PropsWithChildren,
} from 'react';
import { StyleSheet } from 'react-native';
import Animated, { FadeInDown, FadeOutDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTheme } from '@/lib/theme';
import { Text } from './text';

type Kind = 'info' | 'error';
type Show = (text: string, kind?: Kind) => void;

const Context = createContext<Show>(() => {});
const SECONDS = 4;

/** One line at the bottom that says what happened, then leaves. */
export function ToastProvider({ children }: PropsWithChildren) {
    const { colors } = useTheme();
    const insets = useSafeAreaInsets();
    const [toast, setToast] = useState<{
        text: string;
        kind: Kind;
        id: number;
    } | null>(null);
    const show = useCallback<Show>(
        (text, kind = 'info') => setToast({ text, kind, id: Date.now() }),
        [],
    );

    useEffect(() => {
        if (!toast) {
            return;
        }

        const timer = setTimeout(() => setToast(null), SECONDS * 1000);

        return () => clearTimeout(timer);
    }, [toast]);

    return (
        <Context value={show}>
            {children}
            {toast && (
                <Animated.View
                    key={toast.id}
                    entering={FadeInDown}
                    exiting={FadeOutDown}
                    pointerEvents="none"
                    accessibilityLiveRegion="polite"
                    style={[
                        styles.toast,
                        {
                            bottom: insets.bottom + 72,
                            backgroundColor:
                                toast.kind === 'error'
                                    ? colors.danger
                                    : colors.text,
                        },
                    ]}
                >
                    <Text size="small" weight="medium" color="background">
                        {toast.text}
                    </Text>
                </Animated.View>
            )}
        </Context>
    );
}

export function useToast(): Show {
    return use(Context);
}

const styles = StyleSheet.create({
    toast: {
        position: 'absolute',
        start: 16,
        end: 16,
        paddingHorizontal: 16,
        paddingVertical: 12,
        borderRadius: 12,
    },
});
