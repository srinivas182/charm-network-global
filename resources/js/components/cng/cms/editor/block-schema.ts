import { type BlockData, type BlockType } from '../types';

/** Mirrors App\Domain\Website\Blocks::TYPES (the server has the final say on every value). */
export type FieldSpec =
    | { kind: 'text'; label: string; max: number; long?: boolean; hint?: string }
    | { kind: 'html'; label: string }
    | { kind: 'image'; label: string }
    | { kind: 'url'; label: string; hint?: string }
    | { kind: 'choice'; label: string; options: { value: string; label: string }[] }
    | { kind: 'list'; label: string; max: number; item: Record<string, FieldSpec>; itemLabel: string };

const t = (label: string, max: number, long = false, hint?: string): FieldSpec => ({ kind: 'text', label, max, long, hint });
const url = (label: string): FieldSpec => ({ kind: 'url', label, hint: 'A page such as /join or /about, or a full https:// address' });
const styles = (values: string[]): FieldSpec => ({
    kind: 'choice',
    label: 'Style',
    options: values.map((v) => ({ value: v, label: { dark: 'Dark', light: 'Light', crimson: 'Crimson' }[v] ?? v })),
});

export const ICON_LABELS: Record<string, string> = {
    book: 'Book',
    shirt: 'Clothing',
    users: 'People',
    shield: 'Shield',
    globe: 'Globe',
    heart: 'Heart',
    star: 'Star',
    truck: 'Delivery',
    graduation: 'Training',
    sparkles: 'Sparkle',
    phone: 'Phone',
    calendar: 'Calendar',
};

export const SCHEMA: Record<BlockType, { label: string; description: string; fields: Record<string, FieldSpec> }> = {
    hero: {
        label: 'Hero banner',
        description: 'Big headline at the top of a page, with buttons',
        fields: {
            eyebrow: t('Small label above the headline', 60),
            heading: t('Headline', 140),
            text: t('Text under the headline', 400, true),
            image: { kind: 'image', label: 'Picture (optional)' },
            primary_label: t('Main button text', 40),
            primary_url: url('Main button link'),
            secondary_label: t('Second button text', 40),
            secondary_url: url('Second button link'),
            style: styles(['dark', 'light', 'crimson']),
        },
    },
    rich_text: {
        label: 'Text',
        description: 'Paragraphs, headings, lists, and links',
        fields: {
            heading: t('Heading (optional)', 140),
            html: { kind: 'html', label: 'Text' },
            width: {
                kind: 'choice',
                label: 'Width',
                options: [
                    { value: 'narrow', label: 'Narrow (easier to read)' },
                    { value: 'wide', label: 'Wide' },
                ],
            },
        },
    },
    image_text: {
        label: 'Picture and text',
        description: 'A picture beside a heading, text, and a button',
        fields: {
            eyebrow: t('Small label', 60),
            heading: t('Heading', 140),
            html: { kind: 'html', label: 'Text' },
            image: { kind: 'image', label: 'Picture' },
            side: {
                kind: 'choice',
                label: 'Picture side',
                options: [
                    { value: 'right', label: 'Right' },
                    { value: 'left', label: 'Left' },
                ],
            },
            button_label: t('Button text (optional)', 40),
            button_url: url('Button link'),
        },
    },
    features: {
        label: 'Features',
        description: 'Cards with an icon, a title, and a sentence',
        fields: {
            heading: t('Heading', 140),
            intro: t('Introduction', 400, true),
            items: {
                kind: 'list',
                label: 'Cards',
                max: 8,
                itemLabel: 'card',
                item: {
                    icon: { kind: 'choice', label: 'Icon', options: Object.entries(ICON_LABELS).map(([value, label]) => ({ value, label })) },
                    title: t('Title', 80),
                    text: t('Text', 300, true),
                },
            },
        },
    },
    steps: {
        label: 'Steps',
        description: 'Numbered steps, such as how joining works',
        fields: {
            heading: t('Heading', 140),
            intro: t('Introduction', 400, true),
            items: { kind: 'list', label: 'Steps', max: 6, itemLabel: 'step', item: { title: t('Title', 80), text: t('Text', 300, true) } },
        },
    },
    stats: {
        label: 'Numbers',
        description: 'Up to four big numbers on a dark band',
        fields: {
            heading: t('Heading (optional)', 140),
            items: {
                kind: 'list',
                label: 'Numbers',
                max: 4,
                itemLabel: 'number',
                item: { value: t('Number', 20, false, 'Such as 30+ or 2 languages. Never earnings.'), label: t('Label', 80) },
            },
        },
    },
    testimonials: {
        label: 'Testimonials',
        description: 'Quotes from real members (with their permission)',
        fields: {
            heading: t('Heading', 140),
            items: {
                kind: 'list',
                label: 'Quotes',
                max: 6,
                itemLabel: 'quote',
                item: { quote: t('Quote', 500, true, 'No income or health claims.'), name: t('Name', 80), role: t('Role or city', 80) },
            },
        },
    },
    faq: {
        label: 'Questions and answers',
        description: 'Questions that open to show the answer',
        fields: {
            heading: t('Heading', 140),
            items: {
                kind: 'list',
                label: 'Questions',
                max: 20,
                itemLabel: 'question',
                item: { question: t('Question', 200), answer: t('Answer', 1200, true) },
            },
        },
    },
    cta: {
        label: 'Call to action',
        description: 'A colored band with a heading and one button',
        fields: {
            heading: t('Heading', 140),
            text: t('Text', 300, true),
            button_label: t('Button text', 40),
            button_url: url('Button link'),
            style: styles(['crimson', 'dark', 'light']),
        },
    },
    gallery: {
        label: 'Photo gallery',
        description: 'A grid of pictures with captions',
        fields: {
            heading: t('Heading (optional)', 140),
            items: {
                kind: 'list',
                label: 'Pictures',
                max: 12,
                itemLabel: 'picture',
                item: { image: { kind: 'image', label: 'Picture' }, caption: t('Caption', 120) },
            },
        },
    },
    video: {
        label: 'Video',
        description: 'A YouTube or Vimeo video',
        fields: {
            heading: t('Heading (optional)', 140),
            url: { kind: 'url', label: 'YouTube or Vimeo address', hint: 'Such as https://www.youtube.com/watch?v=…' },
            caption: t('Caption', 200),
        },
    },
    books: {
        label: 'Books Package and prices',
        description: 'Live prices from the comp plan (always up to date)',
        fields: { heading: t('Heading', 140), intro: t('Introduction', 400, true) },
    },
    legal: {
        label: 'Legal document',
        description: 'Long text with a "last updated" date',
        fields: { updated: t('Last updated (shown to visitors)', 40), html: { kind: 'html', label: 'Document' } },
    },
};

export function emptyData(type: BlockType): BlockData {
    const data: BlockData = {};
    for (const [name, spec] of Object.entries(SCHEMA[type].fields)) {
        if (spec.kind === 'list') data[name] = [];
        else if (spec.kind === 'choice') data[name] = spec.options[0].value;
        else data[name] = '';
    }
    if (type === 'hero') Object.assign(data, { heading: 'A clear, short headline', primary_label: 'Become a member', primary_url: '/join' });
    if (type === 'cta') Object.assign(data, { heading: 'Ready to begin?', button_label: 'Become a member', button_url: '/join' });
    if (type === 'books') Object.assign(data, { heading: 'What membership includes' });
    return data;
}

export function emptyItem(spec: Extract<FieldSpec, { kind: 'list' }>): Record<string, string> {
    const item: Record<string, string> = {};
    for (const [name, f] of Object.entries(spec.item)) item[name] = f.kind === 'choice' ? f.options[0].value : '';
    return item;
}

/** A one-line summary of a block for the collapsed card. */
export function summary(data: BlockData): string {
    for (const key of ['heading', 'title', 'eyebrow', 'updated']) {
        const v = data[key];
        if (typeof v === 'string' && v.trim()) return v;
    }
    const html = data.html;
    if (typeof html === 'string' && html)
        return html
            .replace(/<[^>]+>/g, ' ')
            .replace(/\s+/g, ' ')
            .trim()
            .slice(0, 80);
    return '';
}
