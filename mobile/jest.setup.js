jest.mock('@react-native-async-storage/async-storage', () =>
    require('@react-native-async-storage/async-storage/jest/async-storage-mock'),
);

// Its real module talks to the phone as soon as it is imported.
jest.mock('expo-notifications', () => ({
    AndroidImportance: { LOW: 2, DEFAULT: 3, HIGH: 4 },
    setNotificationHandler: jest.fn(),
    getLastNotificationResponse: jest.fn(() => null),
    clearLastNotificationResponse: jest.fn(),
    dismissAllNotificationsAsync: jest.fn(async () => {}),
}));

// Only toasts animate; without a phone they just appear.
jest.mock('react-native-reanimated', () => ({
    __esModule: true,
    default: { View: require('react-native').View },
}));
