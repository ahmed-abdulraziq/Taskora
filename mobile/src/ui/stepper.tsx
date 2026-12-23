import { ChevronLeft, ChevronRight } from 'lucide-react-native';
import { StyleSheet, View } from 'react-native';
import { useLocale } from '@/lib/locale';
import { IconButton, Text } from './kit';

/** Moves through weeks or months; there is no next one past today. */
export function Stepper({
    label,
    back,
    next,
    onBack,
    onNext,
}: {
    label: string;
    back: string;
    next: string;
    onBack: () => void;
    onNext?: () => void;
}) {
    const { rtl } = useLocale();

    return (
        <View style={styles.line}>
            <IconButton
                icon={rtl ? ChevronRight : ChevronLeft}
                label={back}
                onPress={onBack}
            />
            <Text weight="semibold" center style={{ flex: 1 }}>
                {label}
            </Text>
            <IconButton
                icon={rtl ? ChevronLeft : ChevronRight}
                label={next}
                disabled={!onNext}
                onPress={() => onNext?.()}
            />
        </View>
    );
}

const styles = StyleSheet.create({
    line: { flexDirection: 'row', alignItems: 'center' },
});
