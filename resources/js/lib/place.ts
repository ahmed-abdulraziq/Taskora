/** Where a browser says it is, the way the server takes it. */
export type Whereabouts = {
    latitude: number;
    longitude: number;
    /** In metres. */
    accuracy: number;
};

/** Why there's no position; each has its own words. */
export type LocateProblem = 'insecure' | 'denied' | 'unavailable';

/** Asks the browser where it is now. Rejects with a LocateProblem. */
export function locate(timeout = 15_000): Promise<Whereabouts> {
    return new Promise((resolve, reject: (why: LocateProblem) => void) => {
        // Browsers only tell pages opened over https (or on this machine).
        if (!window.isSecureContext) {
            return reject('insecure');
        }

        if (!('geolocation' in navigator)) {
            return reject('unavailable');
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) =>
                resolve({
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                    accuracy: coords.accuracy,
                }),
            (error) =>
                reject(
                    error.code === error.PERMISSION_DENIED
                        ? 'denied'
                        : 'unavailable',
                ),
            { enableHighAccuracy: true, timeout, maximumAge: 0 },
        );
    });
}

const NUMBER = '(-?\\d{1,3}(?:\\.\\d+)?)';
const PATTERNS = [
    // The pin of a Google Maps link, before the middle of its view.
    new RegExp(`!3d${NUMBER}!4d${NUMBER}`),
    new RegExp(`[?&](?:q|query|ll|destination)=${NUMBER},\\+?${NUMBER}`),
    new RegExp(`@${NUMBER},${NUMBER}`),
    new RegExp(`^${NUMBER}\\s*[,،\\s]\\s*${NUMBER}$`),
];

/** Reads a point from "30.0444, 31.2357" or a full Google Maps link. */
export function parsePoint(
    text: string,
): { latitude: number; longitude: number } | null {
    const plain = text.trim().replace(/%2C/gi, ',');

    for (const pattern of PATTERNS) {
        const match = pattern.exec(plain);

        if (match) {
            const [latitude, longitude] = [Number(match[1]), Number(match[2])];

            return Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180
                ? { latitude, longitude }
                : null;
        }
    }

    return null;
}

/** A point on Google Maps, to check it's the right one. */
export const mapUrl = (latitude: number, longitude: number) =>
    `https://www.google.com/maps/search/?api=1&query=${latitude},${longitude}`;
