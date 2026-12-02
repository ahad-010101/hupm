import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';

/**
 * A formatting editor for the website's Text blocks.  [D-34]
 *
 * Replaces a raw HTML textarea, so staff can publish a policy without writing
 * <p> and <ul> by hand. It offers exactly what HtmlSanitiser keeps — bold,
 * italics, h3 sub-headings, bullet and numbered lists, links — so nothing the
 * toolbar makes is thrown away on save. The server still sanitises everything
 * (pasted formatting included); this editor is a convenience, not the guard.
 *
 * Admin bundle only. The public site loads no JavaScript (D-05).
 */

const SAFE_LINK = /^(https?:\/\/|mailto:)/i;

const EXTENSIONS = [
    StarterKit.configure({
        // h2 is the block's own heading; inside the body only h3 is allowed.
        heading: { levels: [3] },
        code: false,
        codeBlock: false,
        strike: false,
        horizontalRule: false,
        link: {
            openOnClick: false,
            autolink: true,
            defaultProtocol: 'https',
            protocols: ['mailto'],
            isAllowedUri: (url) => SAFE_LINK.test(url),
        },
    }),
];

function ToolbarButton({ label, pressed, onClick, disabled = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-pressed={pressed === undefined ? undefined : pressed}
            className={`inline-flex min-h-touch items-center rounded-md border px-3 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-40 ${
                pressed
                    ? 'border-brand-600 bg-brand-600 text-white'
                    : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50'
            }`}
        >
            {label}
        </button>
    );
}

export default function RichTextEditor({
    value,
    onChange,
    max = 20000,
    id,
    ariaLabel,
    'aria-describedby': describedBy,
    'aria-invalid': invalid,
}) {
    const editor = useEditor({
        extensions: EXTENSIONS,
        content: value ?? '',
        immediatelyRender: true,
        editorProps: {
            attributes: {
                ...(id ? { id } : {}),
                role: 'textbox',
                'aria-multiline': 'true',
                ...(ariaLabel ? { 'aria-label': ariaLabel } : {}),
                ...(describedBy ? { 'aria-describedby': describedBy } : {}),
                ...(invalid ? { 'aria-invalid': 'true' } : {}),
                class:
                    'min-h-[16rem] space-y-3 px-3 py-2 text-base leading-relaxed text-gray-800 focus:outline-none ' +
                    '[&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_h3]:text-lg [&_h3]:font-semibold ' +
                    '[&_a]:text-brand-700 [&_a]:underline [&_strong]:font-semibold',
            },
        },
        onUpdate: ({ editor: e }) => onChange(e.isEmpty ? '' : e.getHTML()),
    });

    const state = useEditorState({
        editor,
        selector: ({ editor: e }) => ({
            bold: e?.isActive('bold') ?? false,
            italic: e?.isActive('italic') ?? false,
            heading: e?.isActive('heading', { level: 3 }) ?? false,
            bullet: e?.isActive('bulletList') ?? false,
            ordered: e?.isActive('orderedList') ?? false,
            link: e?.isActive('link') ?? false,
        }),
    });

    const length = (value ?? '').length;
    const tooLong = length > max;

    const setLink = () => {
        const current = editor.getAttributes('link').href ?? '';
        // eslint-disable-next-line no-alert
        const entered = window.prompt('Link address — starts with https:// or mailto:', current);

        if (entered === null) {
            return; // Cancelled.
        }

        const url = entered.trim();

        if (url === '') {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            return;
        }

        if (!SAFE_LINK.test(url)) {
            // eslint-disable-next-line no-alert
            window.alert('A link must start with https://, http:// or mailto:. Nothing was changed.');
            return;
        }

        if (editor.state.selection.empty && !state.link) {
            // Nothing selected: insert the address itself as the link text.
            editor
                .chain()
                .focus()
                .insertContent({ type: 'text', text: url.replace(/^mailto:/i, ''), marks: [{ type: 'link', attrs: { href: url } }] })
                .run();
            return;
        }

        editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
    };

    if (!editor) {
        return null;
    }

    return (
        <div>
            <div className="rounded-md border border-gray-300 shadow-sm focus-within:border-brand-600 focus-within:ring-1 focus-within:ring-brand-600">
                <div role="toolbar" aria-label="Formatting" className="flex flex-wrap gap-2 border-b border-gray-200 bg-gray-50 p-2">
                    <ToolbarButton label="Bold" pressed={state.bold} onClick={() => editor.chain().focus().toggleBold().run()} />
                    <ToolbarButton label="Italic" pressed={state.italic} onClick={() => editor.chain().focus().toggleItalic().run()} />
                    <ToolbarButton
                        label="Sub-heading"
                        pressed={state.heading}
                        onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}
                    />
                    <ToolbarButton label="Bullet list" pressed={state.bullet} onClick={() => editor.chain().focus().toggleBulletList().run()} />
                    <ToolbarButton
                        label="Numbered list"
                        pressed={state.ordered}
                        onClick={() => editor.chain().focus().toggleOrderedList().run()}
                    />
                    <ToolbarButton label="Link" pressed={state.link} onClick={setLink} />
                    <ToolbarButton
                        label="Remove link"
                        disabled={!state.link}
                        onClick={() => editor.chain().focus().extendMarkRange('link').unsetLink().run()}
                    />
                </div>
                <EditorContent editor={editor} />
            </div>
            <p className={`mt-1 text-sm ${tooLong ? 'font-semibold text-overdue-fg' : 'text-gray-600'}`} aria-live="polite">
                {length.toLocaleString('en-US')} of {max.toLocaleString('en-US')} characters
                {tooLong && ' — too long to save. Shorten it, or split it into a second Text block.'}
            </p>
        </div>
    );
}
