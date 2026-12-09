import AppLogoIcon from '@/components/app-logo-icon';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

/** D0 · Public landing page — the member-link version arrives in Week 1. */
export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Charm Network Global" />
            <div className="flex min-h-screen flex-col bg-[#15171C] text-white">
                <header className="mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-6">
                    <div className="flex items-center gap-3">
                        <AppLogoIcon className="size-8 fill-current text-[#5FC7B2]" />
                        <span className="font-semibold">Charm Network Global</span>
                    </div>
                    <nav className="flex items-center gap-3 text-sm">
                        {auth.user ? (
                            <Link href={route('dashboard')} className="bg-primary rounded-md px-4 py-2.5 font-semibold">
                                Back office
                            </Link>
                        ) : (
                            <Link href={route('login')} className="rounded-md border border-white/20 px-4 py-2.5 font-semibold">
                                Member login
                            </Link>
                        )}
                    </nav>
                </header>
                <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col justify-center px-6 pb-24">
                    <h1 className="max-w-3xl text-4xl leading-tight font-bold sm:text-6xl">Charm Network Global</h1>
                    <p className="mt-6 max-w-xl text-lg text-white/70">
                        Our new member experience is on its way. Members can sign in to their back office.
                    </p>
                </main>
            </div>
        </>
    );
}
