import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { type SponsorSummary } from '@/types';
import { router } from '@inertiajs/react';
import { Check, LoaderCircle, Search, UserRound } from 'lucide-react';
import { useState } from 'react';

/**
 * Join step 1: who is sponsoring the new member. Visitors who came through a member's link see that
 * member; others can look their sponsor up by ID or link name, or join Charm Network Global directly.
 */
export default function SponsorCard({ sponsor, error }: { sponsor: SponsorSummary; error?: string }) {
    const [ref, setRef] = useState('');
    const [busy, setBusy] = useState(false);
    const [found, setFound] = useState<{ id: number; name: string; root?: boolean } | null | undefined>(undefined);
    const [changing, setChanging] = useState(false);

    // A visitor who opened a member link, including the company's own /3333, sees that sponsor confirmed.
    if ((!sponsor.isRoot || sponsor.viaLink) && !changing) {
        return (
            <section
                aria-label={__('Your sponsor')}
                className="flex items-center gap-4 rounded-xl border border-[#990000]/20 bg-[#990000]/[0.04] p-4"
            >
                <span
                    className="grid size-12 shrink-0 place-items-center rounded-full bg-[#990000] text-lg font-semibold text-white"
                    aria-hidden="true"
                >
                    {sponsor.name.slice(0, 1)}
                </span>
                <div className="min-w-0">
                    <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{__('Your sponsor')}</p>
                    <p className="truncate font-semibold">{sponsor.name}</p>
                    <p className="text-muted-foreground text-sm">
                        {__('Member ID')} {sponsor.id}
                    </p>
                </div>
                <div className="ml-auto flex shrink-0 flex-col items-end gap-1">
                    <Check className="size-5 text-emerald-600" aria-hidden="true" />
                    <button
                        type="button"
                        className="text-sm font-medium text-[#990000] underline underline-offset-2"
                        onClick={() => setChanging(true)}
                    >
                        {__('Change')}
                    </button>
                </div>
            </section>
        );
    }

    const lookup = async () => {
        if (!ref.trim()) return;
        setBusy(true);
        try {
            const res = await fetch(`/join/sponsor-lookup?ref=${encodeURIComponent(ref.trim())}`, { headers: { Accept: 'application/json' } });
            const json = (await res.json()) as { sponsor: { id: number; name: string; root?: boolean } | null };
            setFound(res.ok ? json.sponsor : null);
        } catch {
            setFound(null);
        } finally {
            setBusy(false);
        }
    };

    return (
        <section aria-label={__('Who referred you?')} className="rounded-xl border p-4">
            <p className="font-semibold">{__('Who referred you?')}</p>
            <p className="text-muted-foreground mt-0.5 text-sm">{__('Enter their member ID or link name so they are your sponsor.')}</p>
            <div className="mt-3 flex gap-2">
                <div className="relative min-w-0 flex-1">
                    <UserRound
                        className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                        aria-hidden="true"
                    />
                    <Input
                        value={ref}
                        onChange={(e) => {
                            setRef(e.target.value);
                            setFound(undefined);
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                void lookup();
                            }
                        }}
                        placeholder={__('e.g. 3417 or jane')}
                        aria-label={__('Sponsor ID or link name')}
                        className="pl-9"
                        maxLength={30}
                    />
                </div>
                <Button type="button" variant="outline" onClick={lookup} disabled={busy || !ref.trim()}>
                    {busy ? <LoaderCircle className="animate-spin" /> : <Search />} {__('Find')}
                </Button>
            </div>
            {found === null && <p className="mt-2 text-sm text-red-700">{__('We could not find a member with that ID or link name.')}</p>}
            {found && (
                <div className="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-emerald-50 p-3">
                    <span className="grid size-10 place-items-center rounded-full bg-emerald-600 font-semibold text-white" aria-hidden="true">
                        {found.name.slice(0, 1)}
                    </span>
                    <div>
                        <p className="font-semibold text-emerald-950">{found.name}</p>
                        <p className="text-sm text-emerald-900/80">
                            {__('Member ID')} {found.id}
                        </p>
                    </div>
                    {found.root && sponsor.isRoot ? (
                        <span className="ml-auto flex items-center gap-1 text-sm font-medium text-emerald-800">
                            <Check className="size-4" aria-hidden="true" /> {__('Already selected: you are joining Charm Network Global directly.')}
                        </span>
                    ) : (
                        <Button
                            type="button"
                            className="ml-auto"
                            onClick={() =>
                                router.post(
                                    '/join/sponsor',
                                    { ref: String(found.id) },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setFound(undefined);
                                            setRef('');
                                            setChanging(false);
                                        },
                                    },
                                )
                            }
                        >
                            {found.root ? __('Join Charm Network Global directly') : __('Yes, this is my sponsor')}
                        </Button>
                    )}
                </div>
            )}
            <InputError message={error} className="mt-2" />
            <div className="bg-muted/60 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm">
                <span>
                    {sponsor.isRoot
                        ? __('No sponsor? You will join Charm Network Global directly (sponsor ID :id).', { id: sponsor.id })
                        : __('Currently: :name (ID :id).', { name: sponsor.name, id: sponsor.id })}
                </span>
                {!sponsor.isRoot && (
                    <span className="flex gap-3">
                        <button type="button" className="font-medium underline underline-offset-2" onClick={() => setChanging(false)}>
                            {__('Keep :name', { name: sponsor.name })}
                        </button>
                        <button
                            type="button"
                            className="font-medium text-[#990000] underline underline-offset-2"
                            onClick={() =>
                                router.post(
                                    '/join/sponsor',
                                    { ref: String(sponsor.rootId ?? '') },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setFound(undefined);
                                            setRef('');
                                            setChanging(false);
                                        },
                                    },
                                )
                            }
                        >
                            {__('Remove sponsor')}
                        </button>
                    </span>
                )}
            </div>
        </section>
    );
}
