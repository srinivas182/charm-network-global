import { BrandWordmark } from '@/components/app-logo-icon';
import { Head } from '@inertiajs/react';

interface Endpoint {
    path: string;
    scope: string | null;
    summary: string;
    filters: Record<string, string>;
    schema: string | null;
    list: boolean;
}
interface Props {
    base: string;
    specUrl: string;
    version: string;
    perMinute: number;
    endpoints: Endpoint[];
    schemas: Record<string, Record<string, string>>;
    scopes: Record<string, string>;
    events: Record<string, string>;
}

const verifyNode = `import crypto from 'node:crypto';

// header: the CNG-Signature header, body: the raw request body (string)
export function verify(header, body, secret) {
  const parts = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  const expected = crypto.createHmac('sha256', secret).update(parts.t + '.' + body).digest('hex');
  const fresh = Math.abs(Date.now() / 1000 - Number(parts.t)) < 300; // within 5 minutes
  const a = Buffer.from(expected), b = Buffer.from(parts.v1 ?? '');
  return fresh && a.length === b.length && crypto.timingSafeEqual(a, b);
}`;

const verifyPhp = `function verify(string $header, string $body, string $secret): bool
{
    parse_str(str_replace(',', '&', $header), $parts);
    $expected = hash_hmac('sha256', $parts['t'].'.'.$body, $secret);

    return abs(time() - (int) $parts['t']) < 300 && hash_equals($expected, (string) $parts['v1']);
}`;

function Code({ children }: { children: string }) {
    return <pre className="overflow-x-auto rounded-lg bg-[#1A1617] p-4 text-[13px] leading-relaxed text-white">{children}</pre>;
}

/** Public developer documentation: API v1 and webhooks. */
export default function Developers(p: Props) {
    return (
        <>
            <Head title="Developers · Charm Network Global" />
            <div className="min-h-screen bg-[#F6F6F6] text-[#231F20]">
                <header className="bg-[#231F20] text-white">
                    <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-4 px-4 py-5">
                        <BrandWordmark tone="light" className="h-12" />
                        <span className="text-white/70">Developers · API v1</span>
                        <a href={p.specUrl} className="ml-auto rounded-md bg-[#990000] px-3 py-2 text-sm font-semibold">
                            OpenAPI file
                        </a>
                    </div>
                </header>
                <main className="mx-auto grid max-w-5xl gap-10 px-4 py-10 leading-relaxed">
                    <section className="grid gap-3">
                        <h1 className="text-3xl font-semibold tracking-tight">Connect your tools to Charm Network Global</h1>
                        <p className="max-w-3xl text-lg text-[#4A4446]">
                            A read-only API for CNG&apos;s own accounting, CRM, and reporting tools, and signed webhooks that tell them when something
                            happens. Keys are created by CNG staff only; members cannot create them.
                        </p>
                        <ul className="list-disc pl-6 text-sm text-[#4A4446]">
                            <li>
                                Base address: <code className="font-mono">{p.base}</code>
                            </li>
                            <li>Money is in integer US cents. Times are ISO 8601 in UTC.</li>
                            <li>
                                <strong>Our promise:</strong> v1 only ever gains new fields, endpoints, and events. Nothing is renamed or removed;
                                anything that would break an integration comes as v2, announced at least 90 days ahead. Ignore fields you do not know.
                            </li>
                            <li>Never available: card details, tax numbers, ID images, passwords, meeting links.</li>
                        </ul>
                    </section>

                    <section className="grid gap-3">
                        <h2 className="text-2xl font-semibold">Authentication</h2>
                        <p>Send the key in every request. Each key has only the permissions CNG gave it, and can expire or be revoked at any time.</p>
                        <Code>{`curl ${p.base}/members?status=active&limit=50 \\\n  -H "Authorization: Bearer cng_ab12cd34_…"`}</Code>
                        <table className="w-full text-sm">
                            <tbody className="divide-y">
                                {Object.entries(p.scopes).map(([k, v]) => (
                                    <tr key={k}>
                                        <td className="py-2 pr-4 font-mono text-xs whitespace-nowrap">{k}</td>
                                        <td>{v}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <p className="text-sm text-[#4A4446]">
                            Limits: {p.perMinute} requests a minute per key (answers include X-RateLimit-Remaining; over the limit you get 429 with
                            Retry-After). Errors look like <code className="font-mono">{`{"error": {"code": "forbidden", "message": "…"}}`}</code>{' '}
                            with status 401, 403, 404, 422 or 429.
                        </p>
                    </section>

                    <section className="grid gap-3">
                        <h2 className="text-2xl font-semibold">Paging</h2>
                        <p>
                            Lists are ordered by id. Ask for the next page with <code className="font-mono">after</code> set to the{' '}
                            <code className="font-mono">next_after</code> value of the previous answer; it is null on the last page. This never skips
                            or repeats a record, even while new ones are added.
                        </p>
                        <Code>{`{\n  "data": [ { "id": 3401, … }, … ],\n  "next_after": 3500\n}`}</Code>
                    </section>

                    <section className="grid gap-4">
                        <h2 className="text-2xl font-semibold">Endpoints</h2>
                        {p.endpoints.map((e) => (
                            <div key={e.path} className="grid gap-2 rounded-xl border bg-white p-5">
                                <p className="flex flex-wrap items-center gap-2">
                                    <span className="rounded bg-[#990000] px-2 py-0.5 text-xs font-bold text-white">GET</span>
                                    <code className="font-mono font-semibold">/api/v1{e.path}</code>
                                    {e.scope && <span className="ml-auto rounded-full border px-2 py-0.5 font-mono text-xs">{e.scope}</span>}
                                </p>
                                <p className="text-sm">{e.summary}</p>
                                {Object.keys(e.filters).length > 0 && (
                                    <table className="w-full text-sm">
                                        <tbody className="divide-y">
                                            {Object.entries(e.filters).map(([k, v]) => (
                                                <tr key={k}>
                                                    <td className="py-1.5 pr-4 font-mono text-xs whitespace-nowrap">{k}</td>
                                                    <td className="text-[#4A4446]">{v}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                                {e.schema && p.schemas[e.schema] && (
                                    <details className="text-sm">
                                        <summary className="cursor-pointer font-medium">Fields of {e.schema}</summary>
                                        <table className="mt-2 w-full">
                                            <tbody className="divide-y">
                                                {Object.entries(p.schemas[e.schema]).map(([k, v]) => (
                                                    <tr key={k}>
                                                        <td className="py-1 pr-4 font-mono text-xs">{k}</td>
                                                        <td className="text-[#4A4446]">{v}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </details>
                                )}
                            </div>
                        ))}
                    </section>

                    <section className="grid gap-3">
                        <h2 className="text-2xl font-semibold">Webhooks</h2>
                        <p>
                            CNG staff add your https address and choose events. We POST JSON within seconds and retry for about 9 hours (1, 5, and 30
                            minutes, then 2 and 6 hours) until you answer with any 2xx status. Answer quickly and do the work afterwards.
                        </p>
                        <table className="w-full text-sm">
                            <tbody className="divide-y">
                                {Object.entries(p.events).map(([k, v]) => (
                                    <tr key={k}>
                                        <td className="py-2 pr-4 font-mono text-xs whitespace-nowrap">{k}</td>
                                        <td>{v}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <Code>{`POST https://your-tool.example/cng\nCNG-Event: order.paid\nCNG-Delivery: 5f0c…  (the event id: the same on every retry)\nCNG-Signature: t=1767225600,v1=9a3f…\n\n{\n  "id": "5f0c…",\n  "type": "order.paid",\n  "version": "${p.version}",\n  "created_at": "2027-01-01T00:00:00Z",\n  "data": { "order": { … }, "member": { … } }\n}`}</Code>
                        <h3 className="text-lg font-semibold">Check the signature</h3>
                        <p className="text-sm">
                            Every request is signed with the endpoint&apos;s secret (shown once when the endpoint is added). Reject requests whose
                            signature does not match or that are more than 5 minutes old, and use CNG-Delivery to ignore duplicates.
                        </p>
                        <Code>{verifyNode}</Code>
                        <Code>{verifyPhp}</Code>
                    </section>

                    <section className="grid gap-3">
                        <h2 className="text-2xl font-semibold">Zapier, Make, and similar tools</h2>
                        <ol className="list-decimal pl-6 text-sm">
                            <li>
                                <strong>When something happens (webhooks):</strong> in Zapier choose the trigger “Webhooks by Zapier → Catch Hook”,
                                copy its address, and ask CNG staff to add it as a webhook endpoint with the events you want. Use “Send test event” on
                                A24 to load sample data.
                            </li>
                            <li>
                                <strong>Look something up (API):</strong> use “Webhooks by Zapier → GET” (or an HTTP module in Make) with the header{' '}
                                <code className="font-mono">Authorization: Bearer cng_…</code> and any endpoint above.
                            </li>
                            <li>
                                Tools that read OpenAPI files (Postman, Insomnia, many AI and no-code tools) can import{' '}
                                <a className="text-[#990000] underline" href={p.specUrl}>
                                    the OpenAPI file
                                </a>
                                .
                            </li>
                        </ol>
                    </section>
                </main>
                <footer className="border-t bg-white py-6 text-center text-sm text-[#4A4446]">© Charm Network Global · API v1</footer>
            </div>
        </>
    );
}
