import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Address } from '@/types/commerce';

const countries: [string, string][] = [
    ['US', 'United States'],
    ['CA', 'Canada'],
    ['GB', 'United Kingdom'],
    ['AU', 'Australia'],
    ['NZ', 'New Zealand'],
    ['IE', 'Ireland'],
    ['JM', 'Jamaica'],
    ['ZA', 'South Africa'],
    ['NG', 'Nigeria'],
    ['GH', 'Ghana'],
    ['KE', 'Kenya'],
    ['IN', 'India'],
];

interface Props {
    value: Address;
    onChange: (value: Address) => void;
    errors?: Record<string, string | undefined>;
}

/** Shipping address. US addresses ship for the flat US rate; everywhere else for the international rate. */
export default function AddressFields({ value, onChange, errors = {} }: Props) {
    const set = (key: keyof Address) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => onChange({ ...value, [key]: e.target.value });
    const err = (key: keyof Address) => errors[`ship_to.${key}`];
    const us = value.country === 'US';

    return (
        <div className="grid gap-3">
            <div className="grid gap-1.5">
                <Label htmlFor="ship-name">Full name</Label>
                <Input id="ship-name" autoComplete="shipping name" value={value.name} onChange={set('name')} />
                <InputError message={err('name')} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-country">Country</Label>
                <select
                    id="ship-country"
                    autoComplete="shipping country"
                    className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                    value={value.country}
                    onChange={set('country')}
                >
                    {countries.map(([code, name]) => (
                        <option key={code} value={code}>
                            {name}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-line1">Street address</Label>
                <Input id="ship-line1" autoComplete="shipping address-line1" value={value.line1} onChange={set('line1')} />
                <InputError message={err('line1')} />
            </div>
            <Input
                aria-label="Apartment, suite (optional)"
                placeholder="Apartment, suite (optional)"
                autoComplete="shipping address-line2"
                value={value.line2}
                onChange={set('line2')}
            />
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="ship-city">City</Label>
                    <Input id="ship-city" autoComplete="shipping address-level2" value={value.city} onChange={set('city')} />
                    <InputError message={err('city')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="ship-region">{us ? 'State' : 'State / county'}</Label>
                    <Input
                        id="ship-region"
                        autoComplete="shipping address-level1"
                        placeholder={us ? 'FL' : ''}
                        value={value.region}
                        onChange={set('region')}
                    />
                    <InputError message={err('region')} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="ship-postal">{us ? 'ZIP code' : 'Postcode'}</Label>
                    <Input id="ship-postal" autoComplete="shipping postal-code" value={value.postal_code} onChange={set('postal_code')} />
                    <InputError message={err('postal_code')} />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="ship-phone">Phone for the courier (optional)</Label>
                <Input id="ship-phone" type="tel" autoComplete="shipping tel" value={value.phone} onChange={set('phone')} />
            </div>
        </div>
    );
}
