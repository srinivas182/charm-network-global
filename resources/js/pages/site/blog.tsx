import SiteChrome from '@/components/cng/cms/site-chrome';
import { type SiteChromeProps } from '@/components/cng/cms/types';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';

export interface PostCard {
    slug: string;
    title: string;
    excerpt: string;
    category: string | null;
    author: string;
    cover: string | null;
    date: string | null;
    minutes: number;
}

interface Props extends SiteChromeProps {
    posts: { data: PostCard[]; links: { url: string | null; label: string; active: boolean }[] };
    categories: string[];
    category: string | null;
}

export function formatDate(date: string | null): string {
    if (!date) return '';
    return new Date(date + 'T12:00:00').toLocaleDateString(document.documentElement.lang === 'es' ? 'es' : 'en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}

export function PostCardView({ post }: { post: PostCard }) {
    return (
        <article className="group flex flex-col overflow-hidden rounded-2xl bg-white ring-1 ring-black/5 transition-shadow hover:shadow-lg">
            <Link href={`/blog/${post.slug}`} className="block">
                {post.cover ? (
                    <img src={post.cover} alt="" loading="lazy" className="aspect-[16/9] w-full object-cover" />
                ) : (
                    <div aria-hidden="true" className="relative aspect-[16/9] w-full overflow-hidden bg-[#231F20]">
                        <div className="absolute inset-0 bg-[radial-gradient(60%_70%_at_20%_10%,rgba(153,0,0,0.55),transparent_70%)]" />
                        <img src="/brand/seal-192.png" alt="" className="absolute inset-0 m-auto w-20 opacity-80" />
                    </div>
                )}
            </Link>
            <div className="flex flex-1 flex-col p-6">
                {post.category && <p className="text-xs font-semibold tracking-[0.16em] text-[#990000] uppercase">{post.category}</p>}
                <h2 className="mt-2 text-xl leading-snug font-semibold">
                    <Link href={`/blog/${post.slug}`} className="hover:underline hover:underline-offset-4">
                        {post.title}
                    </Link>
                </h2>
                <p className="mt-3 line-clamp-3 flex-1 leading-relaxed text-[#231F20]/70">{post.excerpt}</p>
                <p className="mt-5 text-sm text-[#231F20]/55">
                    {formatDate(post.date)} · {__(':n min read', { n: post.minutes })}
                </p>
            </div>
        </article>
    );
}

/** Public blog list (/blog). */
export default function Blog({ posts, categories, category, ...chrome }: Props) {
    return (
        <SiteChrome {...chrome}>
            <Head title={__('Blog')} />
            <section className="border-b border-black/5 bg-[#F6F5F4] px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <div className="mx-auto max-w-3xl text-center">
                    <p className="text-xs font-semibold tracking-[0.2em] text-[#990000] uppercase">{__('Blog')}</p>
                    <h1 className="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">{__('News, ideas, and stories')}</h1>
                    <p className="mt-5 text-lg text-[#231F20]/70">{__('From the Charm Network Global community.')}</p>
                </div>
            </section>
            <section className="px-4 py-14 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-7xl">
                    {categories.length > 0 && (
                        <nav aria-label={__('Categories')} className="mb-10 flex flex-wrap justify-center gap-2">
                            {[null, ...categories].map((c) => (
                                <Link
                                    key={c ?? 'all'}
                                    href={c ? `/blog?category=${encodeURIComponent(c)}` : '/blog'}
                                    className={cn(
                                        'rounded-full px-4 py-2 text-sm font-medium ring-1',
                                        category === c ? 'bg-[#231F20] text-white ring-[#231F20]' : 'ring-black/10 hover:bg-black/5',
                                    )}
                                >
                                    {c ?? __('All')}
                                </Link>
                            ))}
                        </nav>
                    )}
                    {posts.data.length === 0 ? (
                        <p className="py-16 text-center text-[#231F20]/60">{__('No posts yet. Please check back soon.')}</p>
                    ) : (
                        <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                            {posts.data.map((p) => (
                                <PostCardView key={p.slug} post={p} />
                            ))}
                        </div>
                    )}
                    {posts.links.length > 3 && (
                        <nav aria-label={__('Pages')} className="mt-12 flex flex-wrap justify-center gap-1">
                            {posts.links.map((l, i) =>
                                l.url ? (
                                    <Link
                                        key={i}
                                        href={l.url}
                                        className={cn(
                                            'min-w-10 rounded-md px-3 py-2 text-center text-sm',
                                            l.active ? 'bg-[#231F20] text-white' : 'hover:bg-black/5',
                                        )}
                                        dangerouslySetInnerHTML={{ __html: l.label }}
                                    />
                                ) : null,
                            )}
                        </nav>
                    )}
                </div>
            </section>
        </SiteChrome>
    );
}
