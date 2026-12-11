import Blocks from '@/components/cng/cms/blocks';
import SiteChrome from '@/components/cng/cms/site-chrome';
import { type Block, type SiteChromeProps } from '@/components/cng/cms/types';
import { Head } from '@inertiajs/react';

interface Props extends SiteChromeProps {
    page: { slug: string; kind: string; title: string; blocks: Block[]; updated: string | null };
    preview: boolean;
}

/** A page of the corporate website, built in A26 (home, About, legal pages…). */
export default function SitePage({ page, preview, ...chrome }: Props) {
    return (
        <SiteChrome {...chrome} preview={preview}>
            <Head title={page.kind === 'home' ? 'Charm Network Global' : page.title} />
            <Blocks blocks={page.blocks} ctx={chrome} updated={page.updated} />
        </SiteChrome>
    );
}
