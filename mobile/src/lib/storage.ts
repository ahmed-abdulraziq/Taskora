import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const TOKEN = 'taskora.token';

/**
 * The API token lives in the phone's keychain. The web build is only for
 * trying the app while developing, and has no keychain.
 */
export const tokenStore = {
    get: () =>
        Platform.OS === 'web'
            ? AsyncStorage.getItem(TOKEN)
            : SecureStore.getItemAsync(TOKEN),
    set: (token: string) =>
        Platform.OS === 'web'
            ? AsyncStorage.setItem(TOKEN, token)
            : SecureStore.setItemAsync(TOKEN, token),
    clear: () =>
        Platform.OS === 'web'
            ? AsyncStorage.removeItem(TOKEN)
            : SecureStore.deleteItemAsync(TOKEN),
};

/** Plain settings: nothing secret. */
export const settings = {
    get: (key: Setting) => AsyncStorage.getItem(`taskora.${key}`),
    set: (key: Setting, value: string) =>
        AsyncStorage.setItem(`taskora.${key}`, value),
    clear: (key: Setting) => AsyncStorage.removeItem(`taskora.${key}`),
};

type Setting = 'server' | 'locale' | 'theme' | 'company';
