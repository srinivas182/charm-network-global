import AdminAssistant from '@/components/cng/admin-assistant';
import HelpChat from '@/components/cng/help-chat';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { MessageCircleQuestion } from 'lucide-react';

/** The Help button on every member back-office page. Opens the help assistant beside the page. */
export default function HelpButton() {
    const { auth } = usePage<SharedData>().props;
    const url = usePage().url;
    if (url.startsWith('/admin')) return auth.isAdmin ? <AdminAssistant /> : null;
    if (!auth.member || url.startsWith('/help')) return null;

    return (
        <Sheet>
            <SheetTrigger asChild>
                <button
                    type="button"
                    className="bg-primary text-primary-foreground fixed right-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-40 inline-flex items-center gap-2 rounded-full px-4 py-3 text-sm font-semibold shadow-lg hover:opacity-95 md:bottom-4 print:hidden"
                >
                    <MessageCircleQuestion className="size-5" aria-hidden /> {__('Help')}
                </button>
            </SheetTrigger>
            <SheetContent side="right" className="flex w-full flex-col gap-3 p-4 sm:max-w-md">
                <SheetHeader className="p-0">
                    <SheetTitle>{__('Help assistant')}</SheetTitle>
                    <SheetDescription>
                        {__('Answers about your account in seconds.')}{' '}
                        <Link href="/help" className="text-primary underline underline-offset-4">
                            {__('Browse all help articles')}
                        </Link>
                    </SheetDescription>
                </SheetHeader>
                <HelpChat className="min-h-0 flex-1" />
            </SheetContent>
        </Sheet>
    );
}
