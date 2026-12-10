import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export default function Pager({ page }: { page: Paginated<unknown> }) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-2 pt-3 text-sm">
            <span className="text-muted-foreground">
                {__('Page')} {page.current_page} {__('of')} {page.last_page} · {page.total} {__('total')}
            </span>
            <div className="flex gap-2">
                <Button asChild variant="outline" size="sm" disabled={!page.prev_page_url}>
                    {page.prev_page_url ? (
                        <Link href={page.prev_page_url} preserveScroll>
                            {__('Previous')}
                        </Link>
                    ) : (
                        <span>{__('Previous')}</span>
                    )}
                </Button>
                <Button asChild variant="outline" size="sm" disabled={!page.next_page_url}>
                    {page.next_page_url ? (
                        <Link href={page.next_page_url} preserveScroll>
                            {__('Next')}
                        </Link>
                    ) : (
                        <span>{__('Next')}</span>
                    )}
                </Button>
            </div>
        </div>
    );
}
