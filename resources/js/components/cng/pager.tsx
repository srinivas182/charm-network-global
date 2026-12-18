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
    from?: number | null;
    to?: number | null;
}

/** The row number to show for the i-th row of this page (1-based across pages). */
export function rowNumber(page: Paginated<unknown>, index: number): number {
    return (page.from ?? 1) + index;
}

/** "Showing 1–25 of 39" and Previous / Next. The count shows even on a single page (test observation). */
export default function Pager({ page }: { page: Paginated<unknown> }) {
    if (page.total === 0) {
        return null;
    }
    const from = page.from ?? 1;
    const to = page.to ?? page.data.length;

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 pt-3 text-sm">
            <span className="text-muted-foreground">
                {__('Showing :from–:to of :total', { from, to, total: page.total })}
                {page.last_page > 1 && ` · ${__('Page')} ${page.current_page} ${__('of')} ${page.last_page}`}
            </span>
            {page.last_page > 1 && (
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
            )}
        </div>
    );
}
