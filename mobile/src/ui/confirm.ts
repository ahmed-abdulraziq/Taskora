import { Alert, Platform } from 'react-native';
import i18n from '@/i18n';

/** Asks before something that can't be taken back. */
export function confirm(
    question: string,
    yes: string,
    onYes: () => void,
    detail?: string,
): void {
    if (Platform.OS === 'web') {
        if (window.confirm(question)) {
            onYes();
        }

        return;
    }

    Alert.alert(question, detail, [
        { text: i18n.t('common.cancel'), style: 'cancel' },
        { text: yes, style: 'destructive', onPress: onYes },
    ]);
}
