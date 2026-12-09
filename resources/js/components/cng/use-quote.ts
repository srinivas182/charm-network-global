import { firstError, postJson } from '@/lib/http';
import { type Address, type Quote } from '@/types/commerce';
import { useEffect, useState } from 'react';

const complete = (a: Address) =>
    a.line1.trim() !== '' && a.city.trim() !== '' && a.region.trim() !== '' && a.postal_code.trim() !== '' && a.name.trim() !== '';

/** Asks the server for the order total (with sales tax) once the address is complete. */
export function useQuote(url: string, address: Address) {
    const [quote, setQuote] = useState<Quote | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | undefined>();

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
                }
            } catch (e) {
                if (!cancelled) {
                    setQuote(null);
                    setError(firstError(e, 'ship_to.postal_code') ?? 'We could not work out the total for this address.');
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

    return { quote, loading, error };
}
