import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { type Address } from '@/types/commerce';
import { usePage } from '@inertiajs/react';

interface Props {
    value: Address;
    onChange: (value: Address) => void;
    errors?: Record<string, string | undefined>;
}

/** Shipping address. Only countries CNG has opened can be chosen (plus the member's own country). */
export default function AddressFields({ value, onChange, errors = {} }: Props) {
    const markets = usePage<SharedData>().props.markets ?? [];
    const market = markets.find((m) => m.code === value.country);
    const set = (key: keyof Address) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => onChange({ ...value, [key]: e.target.value });
    const err = (key: keyof Address) => errors[`ship_to.${key}`];
    const us = value.country === 'US';

    return (
        <div className="grid gap-3">
            <div className="grid gap-1.5">
                <Label htmlFor="ship-name">{__('Full name')}</Label>
                <Input id="ship-name" autoComplete="shipping name" value={value.name} onChange={set('name')} />
                <InputError message={err('name')} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-country">{__('Country')}</Label>
                <select
                    id="ship-country"
                    autoComplete="shipping country"
                    className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                    value={value.country}
                    onChange={set('country')}
                >
                    {!market && <option value={value.country}>{value.country}</option>}
                    {markets.map((m) => (
                        <option key={m.code} value={m.code}>
                            {m.name}
                        </option>
                    ))}
                </select>
                <InputError message={err('country')} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-line1">{__('Street address')}</Label>
                <Input id="ship-line1" autoComplete="shipping address-line1" value={value.line1} onChange={set('line1')} />
                <InputError message={err('line1')} />
            </div>
            <Input
                aria-label={__('Apartment, suite (optional)')}
                placeholder={__('Apartment, suite (optional)')}
                autoComplete="shipping address-line2"
                value={value.line2}
                onChange={set('line2')}
            />
            {/* items-start + content-start: a message under one field no longer pushes the others out of line. */}
            <div className="grid items-start gap-3 sm:grid-cols-3">
                <div className="grid content-start gap-1.5">
                    <Label htmlFor="ship-city">{__('City')}</Label>
                    <Input id="ship-city" autoComplete="shipping address-level2" value={value.city} onChange={set('city')} />
                    <InputError message={err('city')} />
                </div>
                <div className="grid content-start gap-1.5">
                    <Label htmlFor="ship-region">
                        {us ? __('State') : market?.regionRequired ? __('State / province') : __('State / county (optional)')}
                    </Label>
                    <Input
                        id="ship-region"
                        autoComplete="shipping address-level1"
                        placeholder={us ? 'FL' : ''}
                        value={value.region}
                        onChange={set('region')}
                    />
                    <InputError message={err('region')} />
                </div>
                <div className="grid content-start gap-1.5">
                    <Label htmlFor="ship-postal">
                        {us ? __('ZIP code') : market && !market.postalRequired ? __('Postal code (optional)') : __('Postal code')}
                    </Label>
                    <Input id="ship-postal" autoComplete="shipping postal-code" value={value.postal_code} onChange={set('postal_code')} />
                    <InputError message={err('postal_code')} />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-phone">{__('Phone for the courier (optional)')}</Label>
                <Input id="ship-phone" type="tel" autoComplete="shipping tel" value={value.phone} onChange={set('phone')} />
            </div>
        </div>
    );
}
