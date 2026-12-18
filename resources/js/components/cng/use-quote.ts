import { firstError, HttpError, postJson } from '@/lib/http';
import { type Address, type Quote } from '@/types/commerce';
import { useEffect, useState } from 'react';

const complete = (a: Address) =>
    a.line1.trim() !== '' && a.city.trim() !== '' && a.region.trim() !== '' && a.postal_code.trim() !== '' && a.name.trim() !== '';

/** Asks the server for the order total (with sales tax) once the address is complete. */
export function useQuote(url: string, address: Address) {
    const [quote, setQuote] = useState<Quote | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | undefined>();
    // Field problems from the price check, keyed like the form ("ship_to.region"), so each message sits under
    // its own field (test observation: a State message showed under ZIP code).
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!complete(address)) {
            setQuote(null);

            return;
        }

        let cancelled = false;
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const r = await postJson<{ quote: Quote }>(url, { ship_to: address });
                if (!cancelled) {
                    setQuote(r.quote);
                    setError(undefined);
                    setFieldErrors({});
                }
            } catch (e) {
                if (!cancelled) {
                    setQuote(null);
                    const fields: Record<string, string> = {};
                    if (e instanceof HttpError) {
                        for (const [key, messages] of Object.entries(e.errors)) {
                            if (key.startsWith('ship_to.') && messages[0]) fields[key] = messages[0];
                        }
                    }
                    setFieldErrors(fields);
                    // Anything not about one field (e.g. checkout not available yet) is shown as it is.
                    setError(
                        Object.keys(fields).length > 0
                            ? undefined
                            : (firstError(e, 'ship_to.postal_code') ??
                                  (e instanceof HttpError ? Object.values(e.errors)[0]?.[0] : undefined) ??
                                  'We could not work out the total for this address.'),
                    );
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        }, 450);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [url, address]);

    return { quote, loading, error, fieldErrors };
}
