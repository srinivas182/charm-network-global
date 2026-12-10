import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FlaskConical, Plus } from 'lucide-react';

interface Props {
    drafts: { id: number; name: string; base: string; published: string | null; simulations: number; by: string | null; updatedAt: string | null }[];
    canChange: boolean;
}

/** A10 · Plan editor & simulator: the list of drafts. */
export default function PlanSimulator({ drafts, canChange }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ name: '' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Comp plan settings', href: '/admin/comp-plan' },
                { title: 'Plan editor & simulator', href: '/admin/comp-plan/simulator' },
            ]}
        >
            <Head title="Plan editor & simulator" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Plan editor &amp; simulator</h1>
                    <Badge variant="secondary">Screen A10</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Change the comp plan in a draft, then replay real past orders through it. You see the total payout, payout as a share of sales,
                    and exactly which members would gain or lose, before anyone is paid differently. Nothing is live until you publish.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                {canChange && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Start a draft</CardTitle>
                            <CardDescription>It starts as a copy of the latest plan version.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="flex flex-wrap items-start gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/admin/comp-plan/drafts');
                                }}
                            >
                                <div className="grid min-w-64 flex-1 gap-1">
                                    <label htmlFor="draft-name" className="sr-only">
                                        Draft name
                                    </label>
                                    <Input
                                        id="draft-name"
                                        placeholder="e.g. Raise Level 1 Books to $150"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                    <InputError message={form.errors.name} />
                                </div>
                                <Button type="submit" disabled={form.processing || form.data.name.trim().length < 3}>
                                    <Plus className="size-4" /> Start draft
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Drafts</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        {drafts.length === 0 ? (
                            <p className="text-muted-foreground flex items-center gap-2 p-6 text-sm">
                                <FlaskConical className="size-4" aria-hidden /> No drafts yet.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground border-b text-left text-xs">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Draft</th>
                                        <th className="px-4 py-2 font-medium">Based on</th>
                                        <th className="px-4 py-2 font-medium">Runs</th>
                                        <th className="px-4 py-2 font-medium">Status</th>
                                        <th className="px-4 py-2 font-medium">Last change</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {drafts.map((d) => (
                                        <tr key={d.id} className="border-b last:border-0">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/admin/comp-plan/drafts/${d.id}`}
                                                    className="font-medium underline-offset-4 hover:underline"
                                                >
                                                    {d.name}
                                                </Link>
                                                {d.by && <span className="text-muted-foreground block text-xs">by {d.by}</span>}
                                            </td>
                                            <td className="px-4 py-3">{d.base}</td>
                                            <td className="px-4 py-3">{d.simulations}</td>
                                            <td className="px-4 py-3">
                                                {d.published ? (
                                                    <Badge className="bg-emerald-700">Published as {d.published}</Badge>
                                                ) : (
                                                    <Badge variant="outline">Draft</Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">{formatDateTime(d.updatedAt)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
