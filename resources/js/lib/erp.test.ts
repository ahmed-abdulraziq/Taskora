import { describe, expect, it } from 'vitest';
import { draftTotals, formatMoney, round2, trimNumber } from '@/lib/erp';

describe('erp amounts', () => {
    it('adds a draft up the way the server does', () => {
        // The same numbers as ErpDocumentsTest on the server.
        expect(
            draftTotals(
                [
                    { quantity: '3', unit_price: '33.33', tax_rate: '15' },
                    { quantity: '1.5', unit_price: '0.35', tax_rate: '15' },
                    { quantity: '2', unit_price: '50', tax_rate: '0' },
                ],
                '10',
                true,
            ),
        ).toEqual({
            subtotal: 200.52,
            discount: 20.05,
            net: 180.47,
            tax: 13.57,
            total: 194.04,
        });
    });

    it('charges no tax without registration, and survives half-typed numbers', () => {
        const line = { quantity: '1', unit_price: '10', tax_rate: '15' };

        expect(draftTotals([line], '', false).total).toBe(10);
        expect(
            draftTotals([{ ...line, unit_price: '-' }], '0', true).total,
        ).toBe(0);
    });

    it('rounds halves up and trims zeros', () => {
        expect(round2(1.005)).toBe(1.01);
        expect(trimNumber('15.00')).toBe('15');
        expect(trimNumber('100')).toBe('100');
        expect(trimNumber('12.50')).toBe('12.5');
    });

    it('writes amounts with their currency', () => {
        expect(formatMoney('1234.5', 'SAR')).toBe('1,234.50 SAR');
        expect(formatMoney('-0.5', 'EGP')).toBe('-0.50 EGP');
    });
});
