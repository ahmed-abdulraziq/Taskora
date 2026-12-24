import { describe, expect, it } from 'vitest';
import { mapUrl, parsePoint } from '@/lib/place';

describe('parsePoint', () => {
    const tahrir = { latitude: 30.0444, longitude: 31.2357 };

    it('reads plain coordinates', () => {
        expect(parsePoint(' 30.0444, 31.2357 ')).toEqual(tahrir);
        expect(parsePoint('30.0444،31.2357')).toEqual(tahrir);
        expect(parsePoint('-33.86 151.2')).toEqual({
            latitude: -33.86,
            longitude: 151.2,
        });
    });

    it('reads Google Maps links, the pin before the view', () => {
        expect(
            parsePoint(
                'https://www.google.com/maps/place/X/@30.1,31.1,17z/data=!3m1!8m2!3d30.0444!4d31.2357',
            ),
        ).toEqual(tahrir);
        expect(
            parsePoint('https://www.google.com/maps/@30.0444,31.2357,15z'),
        ).toEqual(tahrir);
        expect(
            parsePoint('https://maps.google.com/?q=30.0444%2C31.2357'),
        ).toEqual(tahrir);
        expect(parsePoint(mapUrl(30.0444, 31.2357))).toEqual(tahrir);
    });

    it('refuses what holds no point on earth', () => {
        expect(parsePoint('')).toBeNull();
        expect(parsePoint('https://maps.app.goo.gl/abc123')).toBeNull();
        expect(parsePoint('الدقي، الجيزة')).toBeNull();
        expect(parsePoint('95.1, 31.2')).toBeNull();
    });
});
