import CodeInput from '@/components/cng/code-input';
import DevCodeHint from '@/components/cng/dev-code-hint';
import { Button } from '@/components/ui/button';
import { firstError, postJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { MessageSquare } from 'lucide-react';
import { useState } from 'react';

interface Props {
    /** '/admin/confirm-code' for staff, '/account/confirm-code' for members. */
    endpoint: string;
    code: string;
    onCode: (code: string) => void;
    error?: string;
}

/** Sends a fresh SMS code and collects it, to confirm a sensitive action. */
export default function SmsConfirm({ endpoint, code, onCode, error }: Props) {
    const [state, setState] = useState<'idle' | 'sending' | 'sent'>('idle');
    const [message, setMessage] = useState<string | null>(null);
    const [devCode, setDevCode] = useState<string | null>(null);

    const send = async () => {
        setState('sending');
        try {
            const r = await postJson<{ sent: boolean; retryIn: number; devCode: string | null }>(endpoint);
            setMessage(
                r.sent
                    ? __('Code sent. Check your phone.')
                    : __('A code was sent less than a minute ago and still works. You can ask again in :retryIns.', { retryIn: r.retryIn }),
            );
            setDevCode(r.devCode);
            setState('sent');
        } catch (e) {
            setMessage(firstError(e, 'code') ?? __('Could not send the code. Please try again.'));
            setState('idle');
        }
    };

    return (
        <div className="grid gap-3 rounded-lg border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-medium">{__('Confirm with a code sent to your phone')}</p>
                <Button type="button" variant="outline" size="sm" onClick={send} disabled={state === 'sending'}>
                    <MessageSquare className="size-4" /> {state === 'idle' ? __('Text me a code') : __('Send again')}
                </Button>
            </div>
            {message && <p className="text-muted-foreground text-xs">{message}</p>}
            <DevCodeHint code={devCode} />
            {state !== 'idle' && <CodeInput id="confirm-code" value={code} onChange={onCode} autoFocus={false} />}
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}
