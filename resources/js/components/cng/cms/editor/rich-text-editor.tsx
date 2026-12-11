import { cn } from '@/lib/utils';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Heading2, Heading3, Italic, Link2, List, ListOrdered, Minus, Quote, Redo2, Underline, Undo2, Unlink } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';

interface Props {
    value: string;
    onChange: (html: string) => void;
    placeholder?: string;
    minHeight?: string;
    label?: string;
}

/**
 * Word-processor style editor for website text. It only offers what the server keeps
 * (headings, lists, quotes, bold/italic/underline, links), so what you see is what is published.
 */
export default function RichTextEditor({ value, onChange, placeholder = 'Start writing…', minHeight = '10rem', label }: Props) {
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                codeBlock: false,
                link: { openOnClick: false, autolink: true, protocols: ['mailto', 'tel'], HTMLAttributes: { rel: 'noopener' } },
            }),
        ],
        content: value,
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'cng-prose max-w-none px-3 py-3 text-sm focus:outline-none',
                style: `min-height:${minHeight}`,
                'aria-label': label ?? 'Text',
                'data-placeholder': placeholder,
            },
        },
        onUpdate: ({ editor: e }) => onChange(e.isEmpty ? '' : e.getHTML()),
    });

    // Switching language or block loads new content into the same editor.
    useEffect(() => {
        if (editor && !editor.isFocused && editor.getHTML() !== value) {
            editor.commands.setContent(value || '', { emitUpdate: false });
        }
    }, [editor, value]);

    const state = useEditorState({
        editor,
        selector: ({ editor: e }) =>
            e
                ? {
                      bold: e.isActive('bold'),
                      italic: e.isActive('italic'),
                      underline: e.isActive('underline'),
                      h2: e.isActive('heading', { level: 2 }),
                      h3: e.isActive('heading', { level: 3 }),
                      bullet: e.isActive('bulletList'),
                      ordered: e.isActive('orderedList'),
                      quote: e.isActive('blockquote'),
                      link: e.isActive('link'),
                  }
                : null,
    });

    if (!editor) {
        return <div className="bg-muted/40 h-40 animate-pulse rounded-md border" />;
    }

    const setLink = () => {
        const previous = (editor.getAttributes('link').href as string | undefined) ?? '';
        const url = window.prompt('Link address (https://… or a page such as /join)', previous);
        if (url === null) return;
        if (url.trim() === '') {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            return;
        }
        editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
    };

    return (
        <div className="bg-background focus-within:ring-ring/40 rounded-md border focus-within:ring-2">
            <div className="flex flex-wrap items-center gap-0.5 border-b p-1" role="toolbar" aria-label="Formatting">
                <Tool label="Heading" active={state?.h2} onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}>
                    <Heading2 />
                </Tool>
                <Tool label="Subheading" active={state?.h3} onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}>
                    <Heading3 />
                </Tool>
                <Sep />
                <Tool label="Bold" active={state?.bold} onClick={() => editor.chain().focus().toggleBold().run()}>
                    <Bold />
                </Tool>
                <Tool label="Italic" active={state?.italic} onClick={() => editor.chain().focus().toggleItalic().run()}>
                    <Italic />
                </Tool>
                <Tool label="Underline" active={state?.underline} onClick={() => editor.chain().focus().toggleUnderline().run()}>
                    <Underline />
                </Tool>
                <Sep />
                <Tool label="Bulleted list" active={state?.bullet} onClick={() => editor.chain().focus().toggleBulletList().run()}>
                    <List />
                </Tool>
                <Tool label="Numbered list" active={state?.ordered} onClick={() => editor.chain().focus().toggleOrderedList().run()}>
                    <ListOrdered />
                </Tool>
                <Tool label="Quote" active={state?.quote} onClick={() => editor.chain().focus().toggleBlockquote().run()}>
                    <Quote />
                </Tool>
                <Tool label="Divider" onClick={() => editor.chain().focus().setHorizontalRule().run()}>
                    <Minus />
                </Tool>
                <Sep />
                <Tool label="Add link" active={state?.link} onClick={setLink}>
                    <Link2 />
                </Tool>
                {state?.link && (
                    <Tool label="Remove link" onClick={() => editor.chain().focus().unsetLink().run()}>
                        <Unlink />
                    </Tool>
                )}
                <span className="ml-auto flex">
                    <Tool label="Undo" onClick={() => editor.chain().focus().undo().run()}>
                        <Undo2 />
                    </Tool>
                    <Tool label="Redo" onClick={() => editor.chain().focus().redo().run()}>
                        <Redo2 />
                    </Tool>
                </span>
            </div>
            <EditorContent editor={editor} />
        </div>
    );
}

function Tool({ label, active, onClick, children }: { label: string; active?: boolean; onClick: () => void; children: ReactNode }) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            aria-pressed={active ?? undefined}
            onMouseDown={(e) => e.preventDefault()}
            onClick={onClick}
            className={cn(
                'text-muted-foreground hover:bg-muted hover:text-foreground grid size-8 place-items-center rounded [&_svg]:size-4',
                active && 'bg-muted text-foreground',
            )}
        >
            {children}
        </button>
    );
}

function Sep() {
    return <span className="bg-border mx-1 h-5 w-px" aria-hidden="true" />;
}
