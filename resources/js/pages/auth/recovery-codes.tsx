import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { Head, Link } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

/** Shown once after the phone is verified: codes to sign in if the phone is lost. */
export default function RecoveryCodes({ codes, continueTo }: { codes: string[]; continueTo: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <AuthLayout
            title="Save your recovery codes"
            description="If you lose your phone, each code lets you sign in once. This is the only time they are shown."
        >
            <Head title="Recovery codes" />
            <ul className="bg-muted grid grid-cols-2 gap-2 rounded-lg p-4 font-mono text-sm" aria-label="Recovery codes">
                {codes.map((c) => (
                    <li key={c} className="text-center tracking-wider">
                        {c}
                    </li>
                ))}
            </ul>
            <div className="mt-4 grid gap-3">
                <Button
                    variant="outline"
                    onClick={async () => {
                        await navigator.clipboard.writeText(codes.join('\n'));
                        setCopied(true);
                    }}
                >
                    {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
                    {copied ? 'Copied' : 'Copy codes'}
                </Button>
                <Button asChild>
                    <Link href={continueTo}>I have saved them — continue</Link>
                </Button>
            </div>
        </AuthLayout>
    );
}
