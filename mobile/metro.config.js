const path = require('node:path');
const { getDefaultConfig } = require('expo/metro-config');

const config = getDefaultConfig(__dirname);

// Shared with the web app: its words (@web/i18n/locales), so both apps
// always say the same thing, and helpers that need no browser (@web/lib).
config.watchFolders = [
    ...(config.watchFolders ?? []),
    path.resolve(__dirname, '../resources/js/i18n/locales'),
    path.resolve(__dirname, '../resources/js/lib'),
];

module.exports = config;
