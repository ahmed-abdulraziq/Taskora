import type { ExpoConfig } from 'expo/config';

/**
 * EXPO_PUBLIC_SERVER_URL is the server the app opens with; people can
 * change it from the sign-in screen (a company hosting its own Taskora, or
 * a laptop while developing).
 *
 * TASKORA_ALLOW_HTTP=1 lets an Android build talk to a server without
 * HTTPS. It is for test builds only: never set it for the store.
 */
const allowHttp = process.env.TASKORA_ALLOW_HTTP === '1';
const INDIGO = '#4f39f6';

const config: ExpoConfig = {
    name: 'Taskora',
    slug: 'taskora',
    version: '1.0.0',
    orientation: 'portrait',
    icon: './assets/icon.png',
    scheme: 'taskora',
    userInterfaceStyle: 'automatic',
    ios: {
        bundleIdentifier: 'app.taskora.mobile',
        supportsTablet: true,
        config: { usesNonExemptEncryption: false },
    },
    android: {
        package: 'app.taskora.mobile',
        adaptiveIcon: {
            backgroundColor: INDIGO,
            foregroundImage: './assets/icon-foreground.png',
            monochromeImage: './assets/icon-foreground.png',
        },
        // From Firebase, for push notifications (see README.md).
        ...(process.env.GOOGLE_SERVICES_JSON
            ? { googleServicesFile: process.env.GOOGLE_SERVICES_JSON }
            : {}),
    },
    web: { output: 'single', favicon: './assets/icon.png' },
    plugins: [
        'expo-router',
        'expo-secure-store',
        'expo-font',
        'expo-image',
        'expo-status-bar',
        'expo-web-browser',
        '@react-native-community/datetimepicker',
        // The app sets its own direction from the chosen language, which
        // can differ from the phone's (src/lib/locale.tsx).
        [
            'expo-localization',
            {
                supportsRTL: false,
                supportedLocales: ['ar', 'en'],
            },
        ],
        [
            'expo-notifications',
            {
                icon: './assets/icon-notification.png',
                color: INDIGO,
                defaultChannel: 'default',
            },
        ],
        [
            'expo-image-picker',
            {
                photosPermission:
                    'Taskora attaches the photos you pick to tasks and messages.',
                cameraPermission:
                    'Taskora attaches the photos you take to tasks and messages.',
                microphonePermission: false,
            },
        ],
        [
            'expo-splash-screen',
            {
                backgroundColor: INDIGO,
                image: './assets/icon-foreground.png',
                imageWidth: 160,
            },
        ],
        [
            'expo-build-properties',
            { android: { usesCleartextTraffic: allowHttp } },
        ],
    ],
    experiments: { typedRoutes: true, reactCompiler: true },
    extra: {
        // Set by `npx eas-cli init`; push tokens need it.
        eas: { projectId: process.env.EAS_PROJECT_ID },
    },
};

export default config;
