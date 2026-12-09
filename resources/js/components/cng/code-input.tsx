import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Props {
    value: string;
    onChange: (value: string) => void;
    id?: string;
    label?: string;
    autoFocus?: boolean;
}

/** Six-digit SMS code field. Phones offer the code from the text message automatically. */
export default function CodeInput({ value, onChange, id = 'code', label = '6-digit code', autoFocus = true }: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name="code"
                inputMode="numeric"
                autoComplete="one-time-code"
                pattern="[0-9]*"
                maxLength={6}
                autoFocus={autoFocus}
                value={value}
                onChange={(e) => onChange(e.target.value.replace(/\D/g, '').slice(0, 6))}
                className="h-12 text-center text-2xl font-semibold tracking-[0.5em]"
                placeholder="••••••"
            />
        </div>
    );
}
