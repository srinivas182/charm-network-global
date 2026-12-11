import { type Prices, type SponsorSummary } from '@/types';

export type BlockType =
    'hero' | 'rich_text' | 'image_text' | 'features' | 'steps' | 'stats' | 'testimonials' | 'faq' | 'cta' | 'gallery' | 'video' | 'books' | 'legal';

/** Field values are strings, or lists of items whose values are strings. */
export type BlockData = Record<string, string | Record<string, string>[]>;

export interface Block {
    id: string;
    type: BlockType;
    data: BlockData;
}

export interface PageVersion {
    title: string;
    seo_title: string;
    seo_description: string;
    blocks: Block[];
}

export interface PostVersion {
    title: string;
    excerpt: string;
    body: string;
    seo_title: string;
    seo_description: string;
}

export interface MenuItem {
    label: string;
    url: string;
}

/** Shared props of every public website page. */
export interface SiteChromeProps {
    menus: { header: MenuItem[]; footer: MenuItem[]; legal: MenuItem[]; blog: boolean };
    sponsor: SponsorSummary;
    shopUrl: string;
    prices: Prices;
}

export interface MediaItem {
    id: number;
    url: string;
    alt: string;
    name: string;
    width: number;
    height: number;
    size: number;
}

export const str = (data: BlockData, key: string): string => {
    const v = data[key];
    return typeof v === 'string' ? v : '';
};

export const items = (data: BlockData, key: string): Record<string, string>[] => {
    const v = data[key];
    return Array.isArray(v) ? v : [];
};
