/**
 * Minimal, dependency-free Markdown → HTML for Clara T.'s messages and
 * markdown artifacts. Escapes all HTML first, so output is safe for v-html.
 * Supports: headings, bold, italics, inline code, fenced code, lists,
 * blockquotes, links (http/https only) and paragraphs.
 */
function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function renderInline(text: string): string {
    return text
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*])\*([^*]+)\*/g, '$1<em>$2</em>')
        .replace(
            /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g,
            '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>',
        );
}

export function renderMarkdown(source: string): string {
    const lines = escapeHtml(source).split('\n');
    const html: string[] = [];
    let listType: 'ul' | 'ol' | null = null;
    let inCode = false;
    let paragraph: string[] = [];

    const flushParagraph = (): void => {
        if (paragraph.length) {
            html.push(`<p>${renderInline(paragraph.join('<br>'))}</p>`);
            paragraph = [];
        }
    };
    const closeList = (): void => {
        if (listType) {
            html.push(`</${listType}>`);
            listType = null;
        }
    };

    for (const line of lines) {
        if (line.trim().startsWith('```')) {
            flushParagraph();
            closeList();
            html.push(inCode ? '</code></pre>' : '<pre><code>');
            inCode = !inCode;
            continue;
        }
        if (inCode) {
            html.push(`${line}\n`);
            continue;
        }

        const heading = line.match(/^(#{1,4})\s+(.*)$/);
        const bullet = line.match(/^\s*[-*]\s+(.*)$/);
        const numbered = line.match(/^\s*\d+\.\s+(.*)$/);
        const quote = line.match(/^&gt;\s?(.*)$/);

        if (heading) {
            flushParagraph();
            closeList();
            const level = heading[1].length + 1;
            html.push(`<h${level}>${renderInline(heading[2])}</h${level}>`);
        } else if (bullet || numbered) {
            flushParagraph();
            const type = bullet ? 'ul' : 'ol';
            if (listType !== type) {
                closeList();
                html.push(`<${type}>`);
                listType = type;
            }
            html.push(`<li>${renderInline((bullet ?? numbered)![1])}</li>`);
        } else if (quote) {
            flushParagraph();
            closeList();
            html.push(`<blockquote>${renderInline(quote[1])}</blockquote>`);
        } else if (line.trim() === '') {
            flushParagraph();
            closeList();
        } else {
            closeList();
            paragraph.push(line);
        }
    }

    if (inCode) {
        html.push('</code></pre>');
    }
    flushParagraph();
    closeList();

    return html.join('');
}
