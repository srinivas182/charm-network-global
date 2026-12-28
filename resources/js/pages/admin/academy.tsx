import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Plus } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: number;
    slug: string;
    title: string;
    path: string;
    status: string;
    required: boolean;
    lessons: number;
    flags: number;
    spanish: boolean;
    started: number;
    completed: number;
    avgScore: number | null;
}

interface Props {
    courses: Row[];
    members: number;
    paths: Record<string, string>;
    settings: { pass_mark: number; require_compliance_for_website: boolean };
}

/** A20 · Academy. */
export default function AdminAcademy({ courses, members, paths, settings }: Props) {
    const [showSpanish, setShowSpanish] = useState(false);
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm({ title: { en: '', es: '' }, summary: { en: '', es: '' }, path: 'general' });
    const [s, setS] = useState({ ...settings, reason: '' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Academy', href: '/admin/academy' },
            ]}
        >
            <Head title="Academy" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Academy</h1>
                    <Badge variant="secondary">Screen A20</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Short courses members take in the back office, in English and Spanish. Wording is checked for income, lifestyle, and health
                    claims, like member websites. The starter courses are draft wording for CNG to approve.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Courses</CardTitle>
                        <CardDescription>{members.toLocaleString('en-US')} active or dormant members could take them.</CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground border-y text-left text-xs">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Course</th>
                                    <th className="px-4 py-2 font-medium">Path</th>
                                    <th className="px-4 py-2 text-right font-medium">Lessons</th>
                                    <th className="px-4 py-2 text-right font-medium">Started</th>
                                    <th className="px-4 py-2 text-right font-medium">Completed</th>
                                    <th className="px-4 py-2 text-right font-medium">Avg quiz</th>
                                </tr>
                            </thead>
                            <tbody>
                                {courses.map((c) => (
                                    <tr key={c.id} className="border-b last:border-0">
                                        <td className="px-4 py-3">
                                            <Link href={`/admin/academy/${c.id}`} className="font-medium underline-offset-4 hover:underline">
                                                {c.title}
                                            </Link>
                                            <span className="mt-1 flex flex-wrap gap-1">
                                                {/* The status opens the course too, so a draft can be continued from here (test observation). */}
                                                <Link
                                                    href={`/admin/academy/${c.id}`}
                                                    title={c.status === 'draft' ? 'Continue editing this draft' : 'Open course'}
                                                >
                                                    <Badge className={c.status === 'published' ? 'bg-emerald-700' : 'bg-slate-600'}>
                                                        {c.status === 'draft' ? 'draft · continue editing' : c.status}
                                                    </Badge>
                                                </Link>
                                                {c.required && <Badge variant="outline">required for websites</Badge>}
                                                {!c.spanish && <Badge variant="outline">no Spanish yet</Badge>}
                                                {c.flags > 0 && (
                                                    <Badge variant="outline" className="border-amber-400 text-amber-800">
                                                        <AlertTriangle className="size-3" /> {c.flags} flagged
                                                    </Badge>
                                                )}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">{c.path}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{c.lessons}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{c.started}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{c.completed}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{c.avgScore === null ? '—' : `${c.avgScore}%`}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">New course</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/admin/academy');
                                }}
                            >
                                <Input
                                    aria-label="Title"
                                    placeholder="Title"
                                    value={form.data.title.en}
                                    onChange={(e) => form.setData('title', { ...form.data.title, en: e.target.value })}
                                />
                                {/* Spanish is optional: hidden until asked for (test observation). Members using Español see it. */}
                                {showSpanish ? (
                                    <Input
                                        aria-label="Spanish title (optional)"
                                        placeholder="Título en español (optional)"
                                        value={form.data.title.es}
                                        onChange={(e) => form.setData('title', { ...form.data.title, es: e.target.value })}
                                    />
                                ) : (
                                    <button
                                        type="button"
                                        className="text-muted-foreground w-fit text-xs underline underline-offset-4"
                                        onClick={() => setShowSpanish(true)}
                                    >
                                        + Add a Spanish title (optional, for members who use Español)
                                    </button>
                                )}
                                <select
                                    aria-label="Path"
                                    className="rounded-md border px-3 py-2 text-sm"
                                    value={form.data.path}
                                    onChange={(e) => form.setData('path', e.target.value)}
                                >
                                    {Object.entries(paths).map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.title} />
                                <Button type="submit" className="w-fit" disabled={form.processing}>
                                    <Plus className="size-4" /> Create draft
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Settings</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <label className="grid gap-1 text-sm font-medium">
                                Quiz pass mark (%)
                                <Input
                                    inputMode="numeric"
                                    value={String(s.pass_mark)}
                                    onChange={(e) => setS({ ...s, pass_mark: Number(e.target.value.replace(/\D/g, '')) || 0 })}
                                />
                            </label>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={s.require_compliance_for_website}
                                    onChange={(e) => setS({ ...s, require_compliance_for_website: e.target.checked })}
                                />
                                Members must finish the required courses (“Sharing honestly”) before publishing their website. TO BE CONFIRMED by CNG.
                            </label>
                            <Input
                                aria-label="Reason for the change"
                                placeholder="Reason (kept in the audit log)"
                                value={s.reason}
                                onChange={(e) => setS({ ...s, reason: e.target.value })}
                            />
                            <InputError message={errors.reason ?? errors.pass_mark} />
                            <Button
                                className="w-fit"
                                variant="outline"
                                disabled={s.reason.trim().length < 5}
                                onClick={() => router.put('/admin/academy/settings', s, { preserveScroll: true })}
                            >
                                Save settings
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
