export type SectionType = 'hero' | 'story' | 'books' | 'clothing' | 'how' | 'faq' | 'video' | 'social' | 'contact' | 'join' | 'banner';

export interface SiteSection {
    id: string;
    type: SectionType;
    enabled: boolean;
    /** Sprint 25g · layout picked by the member; "auto" follows the design. */
    layout?: string;
    data: Record<string, string> & { items?: string[] };
}

/** Sprint 25g · a CNG-approved banner, already in the site's language. */
export interface SiteBanner {
    id: number;
    title: string;
    text: string;
    tone: 'accent' | 'dark' | 'light' | 'celebrate';
    cta: 'books' | 'shop' | 'join' | 'contact' | null;
}

export interface SiteContent {
    template: 'modern' | 'classic' | 'bold' | 'minimal' | 'elegant' | 'fresh' | 'boutique' | 'spotlight';
    theme: { accent: string; font: 'sans' | 'serif' };
    language: 'en' | 'es';
    description: string;
    sections: SiteSection[];
}

export interface SiteProps {
    site: SiteContent;
    mode: 'live' | 'preview' | 'review';
    member: { id: number; name: string; firstName: string; photo: string | null };
    links: { join: string; books: string; shop: string; disclosure: string; ask: string };
    prices: { books: string; shippingUs: string };
    faq: Record<string, { q: string; a: string }>;
    banners?: Record<string, SiteBanner>;
}

export const ACCENTS: Record<string, { hex: string; soft: string; name: string }> = {
    crimson: { hex: '#990000', soft: '#F7ECEC', name: 'Crimson' },
    noir: { hex: '#231F20', soft: '#EFEDEE', name: 'Noir' },
    emerald: { hex: '#0E6B5C', soft: '#E7F3F0', name: 'Emerald' },
    navy: { hex: '#1E3A8A', soft: '#E8EDFA', name: 'Navy' },
    plum: { hex: '#6B2D5C', soft: '#F5EAF2', name: 'Plum' },
    coral: { hex: '#C2410C', soft: '#FDEEE6', name: 'Coral' },
    gold: { hex: '#8A6A12', soft: '#F8F1DE', name: 'Gold' },
    slate: { hex: '#334155', soft: '#EEF1F5', name: 'Slate' },
    teal: { hex: '#0F766E', soft: '#E6F4F2', name: 'Teal' },
    rose: { hex: '#BE185D', soft: '#FCEAF2', name: 'Rose' },
    forest: { hex: '#2F5D3A', soft: '#EAF2EC', name: 'Forest' },
    indigo: { hex: '#4338CA', soft: '#ECEBFB', name: 'Indigo' },
};

/** Words the site itself shows, in the language the member chose for their site. */
const WORDS = {
    en: {
        distributor: 'Independent Distributor',
        join: 'Join my team',
        books: 'Get the Books Package',
        shop: 'Shop the collection',
        contact: 'Ask me a question',
        perBook: 'per book',
        shipping: 'Shipping :price in the US',
        monthly: 'Monthly auto-ship or one-time purchase',
        shopNow: 'Shop now',
        joinNow: 'Join now',
        steps: [
            ['Join', 'Create your account with me and choose a yearly membership plan.'],
            ['Get your book', 'Start a Books Package. Monthly auto-ship keeps you active.'],
            ['Share', 'Get your own link to the books and the Billy Isaac collection.'],
            ['Earn on product sales', 'Commissions come from product purchases only, never from sign-ups or fees.'],
        ],
        name: 'Your name',
        email: 'Email',
        phone: 'Phone (optional)',
        message: 'Your question',
        consentEmail: 'You may email me about my question and CNG products.',
        consentSms: 'You may text me about my question. Message and data rates may apply. Reply STOP to opt out.',
        send: 'Send',
        sent: 'Thank you! Your question is on its way. I will reply soon.',
        previewForm: 'The form works on your live website.',
        disclosure: 'Income Disclosure Statement',
        footer: ':name is an independent distributor of Charm Network Global. This website is managed by the distributor using tools provided by CNG.',
        follow: 'Follow me',
        noPhoto: 'Add your photo',
    },
    es: {
        distributor: 'Distribuidor independiente',
        join: 'Únete a mi equipo',
        books: 'Obtén el paquete de libros',
        shop: 'Compra la colección',
        contact: 'Pregúntame',
        perBook: 'por libro',
        shipping: 'Envío :price en EE. UU.',
        monthly: 'Envío automático mensual o compra única',
        shopNow: 'Comprar ahora',
        joinNow: 'Únete ahora',
        steps: [
            ['Únete', 'Crea tu cuenta conmigo y elige un plan de membresía anual.'],
            ['Recibe tu libro', 'Empieza un paquete de libros. El envío automático mensual te mantiene activo.'],
            ['Comparte', 'Obtén tu propio enlace a los libros y a la colección Billy Isaac.'],
            ['Gana con ventas de productos', 'Las comisiones vienen solo de compras de productos, nunca de inscripciones ni cuotas.'],
        ],
        name: 'Tu nombre',
        email: 'Correo electrónico',
        phone: 'Teléfono (opcional)',
        message: 'Tu pregunta',
        consentEmail: 'Puedes escribirme por correo sobre mi pregunta y los productos de CNG.',
        consentSms: 'Puedes enviarme mensajes de texto sobre mi pregunta. Pueden aplicarse tarifas. Responde STOP para cancelar.',
        send: 'Enviar',
        sent: '¡Gracias! Tu pregunta va en camino. Te responderé pronto.',
        previewForm: 'El formulario funciona en tu sitio publicado.',
        disclosure: 'Declaración de ingresos',
        footer: ':name es distribuidor independiente de Charm Network Global. Este sitio lo gestiona el distribuidor con herramientas de CNG.',
        follow: 'Sígueme',
        noPhoto: 'Agrega tu foto',
    },
} as const;

export type SiteWords = (typeof WORDS)['en'];

export function siteWords(language: string): SiteWords {
    return (language === 'es' ? WORDS.es : WORDS.en) as SiteWords;
}
