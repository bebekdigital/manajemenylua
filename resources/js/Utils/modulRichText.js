import katex from 'katex';

/**
 * Split a Markdown pipe-table row into cells without breaking escaped pipes (\|)
 * or pipes inside inline/display math ($|x|$, $$|x|$$).
 */
export function splitPipeRow(line) {
    let trimmed = String(line ?? '').trim();
    if (trimmed.startsWith('|')) {
        trimmed = trimmed.slice(1);
    }
    if (trimmed.endsWith('|') && !trimmed.endsWith('\\|')) {
        trimmed = trimmed.slice(0, -1);
    }

    const cells = [];
    let current = '';
    let inInlineMath = false;
    let inDisplayMath = false;

    for (let i = 0; i < trimmed.length; i += 1) {
        const ch = trimmed[i];
        const next = trimmed[i + 1] ?? '';

        if (ch === '\\' && next === '|') {
            current += '|';
            i += 1;
            continue;
        }

        if (ch === '\\' && next === '$') {
            current += '\\$';
            i += 1;
            continue;
        }

        if (ch === '$' && next === '$') {
            inDisplayMath = !inDisplayMath;
            current += '$$';
            i += 1;
            continue;
        }

        if (ch === '$' && !inDisplayMath) {
            inInlineMath = !inInlineMath;
            current += '$';
            continue;
        }

        if (ch === '|' && !inInlineMath && !inDisplayMath) {
            cells.push(current.trim());
            current = '';
            continue;
        }

        current += ch;
    }

    cells.push(current.trim());
    return cells;
}

export function parseSeparatorAlignments(line) {
    const trimmed = String(line ?? '').trim();
    if (!trimmed.includes('|') && !/^\s*:?-{2,}:?\s*$/.test(trimmed)) {
        return null;
    }

    const cells = splitPipeRow(trimmed);
    if (cells.length === 0) {
        return null;
    }

    const alignments = [];
    for (const cell of cells) {
        const token = cell.trim();
        if (!/^:?-{2,}:?$/.test(token)) {
            return null;
        }
        if (token.startsWith(':') && token.endsWith(':')) {
            alignments.push('center');
        } else if (token.endsWith(':')) {
            alignments.push('right');
        } else {
            alignments.push('left');
        }
    }

    return alignments;
}

function unescapeCellBreaks(cellText) {
    return String(cellText ?? '')
        .replace(/<br\s*\/?>/gi, '\n')
        .trim();
}

function escapeCellBreaks(cellText) {
    return String(cellText ?? '')
        .replace(/\r?\n/g, '<br>')
        .replace(/\|/g, (match, offset, full) => {
            // Keep pipes inside $...$ / $$...$$ intact
            let inInline = false;
            let inDisplay = false;
            for (let i = 0; i < offset; i += 1) {
                if (full[i] === '\\' && full[i + 1] === '$') {
                    i += 1;
                    continue;
                }
                if (full[i] === '$' && full[i + 1] === '$') {
                    inDisplay = !inDisplay;
                    i += 1;
                    continue;
                }
                if (full[i] === '$' && !inDisplay) {
                    inInline = !inInline;
                }
            }
            return inInline || inDisplay ? '|' : '\\|';
        })
        .trim();
}

/**
 * Parse raw Modul Ajar section text into ordered blocks of 'text' and 'table'.
 */
export function parseRichBlocks(rawText) {
    const normalized = String(rawText ?? '').replace(/\r\n/g, '\n');
    if (normalized.trim() === '') {
        return [];
    }

    const lines = normalized.split('\n');
    const blocks = [];
    let textBuffer = [];
    let i = 0;

    const flushText = () => {
        if (textBuffer.length === 0) {
            return;
        }
        const joined = textBuffer.join('\n').replace(/^\n+|\n+$/g, '');
        if (joined !== '') {
            blocks.push({ type: 'text', content: joined });
        }
        textBuffer = [];
    };

    while (i < lines.length) {
        const line = lines[i];
        const nextLine = i + 1 < lines.length ? lines[i + 1] : '';
        const trimmedLine = line.trim();
        const imgMatch = trimmedLine.match(/^!\[([^\]]*)\]\(([^)\s]+)\)$/)
            || trimmedLine.match(/^!\(\s*((?:\/pembelajaran\/perangkat\/rpp\/images\/|https?:\/\/)[^)\s]+)\s*\)$/);

        if (imgMatch) {
            flushText();
            const isBareImage = imgMatch.length === 2;
            blocks.push({
                type: 'image',
                alt: isBareImage ? 'Ilustrasi Materi' : imgMatch[1].trim(),
                src: isBareImage ? imgMatch[1].trim() : imgMatch[2].trim(),
            });
            i += 1;
            continue;
        }

        const alignments = line.includes('|') ? parseSeparatorAlignments(nextLine) : null;

        if (alignments && alignments.length > 0) {
            flushText();

            const rawHeaders = splitPipeRow(line).map(unescapeCellBreaks);
            const colCount = Math.max(rawHeaders.length, alignments.length);
            const headers = Array.from({ length: colCount }, (_, idx) => rawHeaders[idx] ?? `Kolom ${idx + 1}`);
            const normalizedAlign = Array.from({ length: colCount }, (_, idx) => alignments[idx] ?? 'left');

            const rows = [];
            i += 2;

            while (i < lines.length) {
                const rowLine = lines[i];
                if (rowLine.trim() === '' || !rowLine.includes('|')) {
                    break;
                }
                // Stop if a new heading table starts immediately
                if (i + 1 < lines.length && parseSeparatorAlignments(lines[i + 1])) {
                    break;
                }
                const cells = splitPipeRow(rowLine).map(unescapeCellBreaks);
                const padded = Array.from({ length: headers.length }, (_, idx) => cells[idx] ?? '');
                rows.push(padded);
                i += 1;
            }

            blocks.push({
                type: 'table',
                headers,
                alignments: normalizedAlign,
                rows: rows.length > 0 ? rows : [Array.from({ length: headers.length }, () => '')],
            });
            continue;
        }

        textBuffer.push(line);
        i += 1;
    }

    flushText();
    return blocks;
}

export function serializeTableBlock(tableBlock) {
    const headers = Array.isArray(tableBlock.headers) && tableBlock.headers.length > 0
        ? tableBlock.headers
        : ['Kolom 1', 'Kolom 2'];
    const alignments = tableBlock.alignments || [];

    const headerRow = `| ${headers.map((h) => escapeCellBreaks(h) || ' ').join(' | ')} |`;
    const sepRow = `| ${headers
        .map((_, idx) => {
            const align = alignments[idx] || 'left';
            if (align === 'center') return ':---:';
            if (align === 'right') return '---:';
            return '---';
        })
        .join(' | ')} |`;

    const dataRows = (tableBlock.rows || []).map((row) => {
        const padded = Array.from({ length: headers.length }, (_, idx) => escapeCellBreaks(row?.[idx] ?? ''));
        return `| ${padded.join(' | ')} |`;
    });

    return [headerRow, sepRow, ...dataRows].join('\n');
}

export function serializeRichBlocks(blocks) {
    return (blocks || [])
        .map((block) => {
            if (block.type === 'table') {
                return serializeTableBlock(block);
            }
            if (block.type === 'image') {
                const src = String(block.src ?? '').trim();
                if (!src) return '';
                const alt = String(block.alt ?? 'Ilustrasi Materi').replace(/[\r\n\[\]]/g, ' ').trim();
                return `![${alt}](${src})`;
            }
            return String(block.content ?? '').replace(/^\n+|\n+$/g, '');
        })
        .filter((part) => part !== '')
        .join('\n\n');
}

export function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

export function hasMathExpression(text) {
    const src = String(text ?? '');
    if (/\$\$[\s\S]+?\$\$|\\\[[\s\S]+?\\\]|\\\([\s\S]+?\\\)|\$(?!\s)([^\n$]+?)(?<!\s)\$/.test(src)) {
        return true;
    }
    return /\\(?:d?frac|sqrt|int|sum|prod|lim|times|div|pm|leq?|geq?|neq?|approx|infty|alpha|beta|gamma|delta|theta|pi|sigma|omega|Delta|Sigma|Omega|angle|triangle|perp|parallel|in|notin|subset|cup|cap|rightarrow|Rightarrow)\b/.test(src);
}

const LATEX_SYMBOLS = {
    '\\alpha': 'α',
    '\\beta': 'β',
    '\\gamma': 'γ',
    '\\delta': 'δ',
    '\\epsilon': 'ε',
    '\\varepsilon': 'ε',
    '\\zeta': 'ζ',
    '\\eta': 'η',
    '\\theta': 'θ',
    '\\iota': 'ι',
    '\\kappa': 'κ',
    '\\lambda': 'λ',
    '\\mu': 'μ',
    '\\nu': 'ν',
    '\\xi': 'ξ',
    '\\pi': 'π',
    '\\rho': 'ρ',
    '\\sigma': 'σ',
    '\\tau': 'τ',
    '\\phi': 'φ',
    '\\varphi': 'φ',
    '\\chi': 'χ',
    '\\psi': 'ψ',
    '\\omega': 'ω',
    '\\Gamma': 'Γ',
    '\\Delta': 'Δ',
    '\\Theta': 'Θ',
    '\\Lambda': 'Λ',
    '\\Sigma': 'Σ',
    '\\Phi': 'Φ',
    '\\Psi': 'Ψ',
    '\\Omega': 'Ω',
    '\\times': '×',
    '\\cdot': '·',
    '\\div': '÷',
    '\\pm': '±',
    '\\mp': '∓',
    '\\leq': '≤',
    '\\le': '≤',
    '\\geq': '≥',
    '\\ge': '≥',
    '\\neq': '≠',
    '\\ne': '≠',
    '\\approx': '≈',
    '\\equiv': '≡',
    '\\propto': '∝',
    '\\infty': '∞',
    '\\sum': '∑',
    '\\prod': '∏',
    '\\int': '∫',
    '\\partial': '∂',
    '\\nabla': '∇',
    '\\forall': '∀',
    '\\exists': '∃',
    '\\in': '∈',
    '\\notin': '∉',
    '\\subset': '⊂',
    '\\subseteq': '⊆',
    '\\supset': '⊃',
    '\\supseteq': '⊇',
    '\\cup': '∪',
    '\\cap': '∩',
    '\\emptyset': '∅',
    '\\rightarrow': '→',
    '\\to': '→',
    '\\leftarrow': '←',
    '\\leftrightarrow': '↔',
    '\\Rightarrow': '⇒',
    '\\Leftarrow': '⇐',
    '\\Leftrightarrow': '⇔',
    '\\angle': '∠',
    '\\triangle': '△',
    '\\perp': '⊥',
    '\\parallel': '∥',
    '\\sim': '~',
    '\\circ': '°',
    '\\degree': '°',
    '\\ldots': '…',
    '\\cdots': '⋯',
    '\\dots': '…',
    '\\quad': ' ',
    '\\qquad': '  ',
    '\\;': ' ',
    '\\,': ' ',
    '\\%': '%',
};

function readBraceGroup(str, startIdx) {
    if (str[startIdx] !== '{') {
        return null;
    }
    let depth = 0;
    for (let i = startIdx; i < str.length; i += 1) {
        if (str[i] === '{') depth += 1;
        else if (str[i] === '}') {
            depth -= 1;
            if (depth === 0) {
                return {
                    content: str.slice(startIdx + 1, i),
                    nextIdx: i + 1,
                };
            }
        }
    }
    return null;
}

function replaceCommandWithArg(input, cmdName, transformFn) {
    let out = input;
    const token = `\\${cmdName}`;
    let safety = 0;
    while (safety < 40) {
        const idx = out.indexOf(token);
        if (idx === -1) break;
        const afterToken = out.slice(idx + token.length);
        const leadingSpaceLen = afterToken.length - afterToken.trimStart().length;
        const braceStart = idx + token.length + leadingSpaceLen;
        const firstGroup = readBraceGroup(out, braceStart);
        if (!firstGroup) break;
        const replacement = transformFn(firstGroup.content);
        out = out.slice(0, idx) + replacement + out.slice(firstGroup.nextIdx);
        safety += 1;
    }
    return out;
}

function replaceCommandWithTwoArgs(input, cmdName, transformFn) {
    let out = input;
    const token = `\\${cmdName}`;
    let safety = 0;
    while (safety < 40) {
        const idx = out.indexOf(token);
        if (idx === -1) break;
        let cursor = idx + token.length;
        while (cursor < out.length && /\s/.test(out[cursor])) cursor += 1;
        const g1 = readBraceGroup(out, cursor);
        if (!g1) break;
        cursor = g1.nextIdx;
        while (cursor < out.length && /\s/.test(out[cursor])) cursor += 1;
        const g2 = readBraceGroup(out, cursor);
        if (!g2) break;
        const replacement = transformFn(g1.content, g2.content);
        out = out.slice(0, idx) + replacement + out.slice(g2.nextIdx);
        safety += 1;
    }
    return out;
}

export function renderMathToWordHtml(latex, displayMode = false) {
    let html = escapeHtml(latex.trim());

    html = html
        .replace(/\\left/g, '')
        .replace(/\\right/g, '')
        .replace(/\\\\/g, '<br/>')
        .replace(/\\text\s*\{([^{}]*)\}/g, '$1')
        .replace(/\\mathrm\s*\{([^{}]*)\}/g, '$1')
        .replace(/\\textbf\s*\{([^{}]*)\}/g, '<strong>$1</strong>')
        .replace(/\\mathbf\s*\{([^{}]*)\}/g, '<strong>$1</strong>');

    html = replaceCommandWithTwoArgs(html, 'frac', (num, den) => {
        const cleanNum = /^[A-Za-z0-9]+$/.test(num.trim()) ? num.trim() : `(${num.trim()})`;
        const cleanDen = /^[A-Za-z0-9]+$/.test(den.trim()) ? den.trim() : `(${den.trim()})`;
        return `<sup>${cleanNum}</sup>&frasl;<sub>${cleanDen}</sub>`;
    });
    html = replaceCommandWithTwoArgs(html, 'dfrac', (num, den) => {
        const cleanNum = /^[A-Za-z0-9]+$/.test(num.trim()) ? num.trim() : `(${num.trim()})`;
        const cleanDen = /^[A-Za-z0-9]+$/.test(den.trim()) ? den.trim() : `(${den.trim()})`;
        return `<sup>${cleanNum}</sup>&frasl;<sub>${cleanDen}</sub>`;
    });
    html = html.replace(/\\sqrt\s*\[([^\]]+)\]\s*\{([^{}]+)\}/g, '<sup>$1</sup>√($2)');
    html = replaceCommandWithArg(html, 'sqrt', (inner) => `√(${inner})`);
    html = replaceCommandWithArg(html, 'overline', (inner) => `<span style="text-decoration:overline;">${inner}</span>`);

    // Sort longest command names first so \leq isn't matched by \le
    const sortedCmds = Object.keys(LATEX_SYMBOLS).sort((a, b) => b.length - a.length);
    for (const cmd of sortedCmds) {
        html = html.split(cmd).join(LATEX_SYMBOLS[cmd]);
    }

    html = html.replace(/\\(lim|sin|cos|tan|cot|sec|csc|log|ln|exp)\b/g, '$1');

    // Superscripts & subscripts (braced, parenthesized, then single char)
    html = html
        .replace(/\^\s*\{([^{}]+)\}/g, '<sup>$1</sup>')
        .replace(/\^\s*\(([^()]+)\)/g, '<sup>$1</sup>')
        .replace(/_\s*\{([^{}]+)\}/g, '<sub>$1</sub>')
        .replace(/\^([A-Za-z0-9+\-])/g, '<sup>$1</sup>')
        .replace(/_([A-Za-z0-9+\-])/g, '<sub>$1</sub>');

    // Clean any leftover redundant braces inside math expression
    html = html.replace(/\{([^{}]+)\}/g, '$1');

    if (displayMode) {
        return `<div style="text-align:center;margin:6px 0;font-family:'Cambria Math','Times New Roman',serif;">${html}</div>`;
    }

    return `<span style="font-family:'Cambria Math','Times New Roman',serif;">${html}</span>`;
}

function renderLatexSegment(expr, displayMode, mathMode) {
    const trimmed = String(expr ?? '').trim();
    if (!trimmed) {
        return '';
    }

    if (mathMode === 'word') {
        return renderMathToWordHtml(trimmed, displayMode);
    }

    try {
        const katexExpr = trimmed.replace(/\^\s*\(([^()]+)\)/g, '^{$1}');
        return katex.renderToString(katexExpr, {
            displayMode,
            throwOnError: false,
            strict: false,
            output: 'htmlAndMathml',
        });
    } catch {
        return escapeHtml(displayMode ? `$$${trimmed}$$` : `$${trimmed}$`);
    }
}

/**
 * Render inline text (Markdown **bold**, `code`, and $...$ / $$...$$ math) to safe HTML.
 */
export function renderInlineRichHtml(text, mathMode = 'katex') {
    const src = String(text ?? '');
    if (src === '') {
        return '';
    }

    const mathTokens = [];
    const storeMath = (expr, displayMode) => {
        const idx = mathTokens.length;
        mathTokens.push(renderLatexSegment(expr, displayMode, mathMode));
        return `\u0000MODULMATH${idx}\u0000`;
    };

    // Temporarily protect escaped dollars \$
    let working = src.replace(/\\\$/g, '\u0000ESCAPEDDOLLAR\u0000');

    // 1. Display math $$...$$ and \[...\]
    working = working.replace(/\$\$([\s\S]+?)\$\$/g, (_, expr) => storeMath(expr, true));
    working = working.replace(/\\\[([\s\S]+?)\\\]/g, (_, expr) => storeMath(expr, true));

    // 2. Inline math \(...\) and $...$ (single line, non-space boundary)
    working = working.replace(/\\\(([\s\S]+?)\\\)/g, (_, expr) => storeMath(expr, false));
    working = working.replace(/\$(?!\s)([^\n$]+?)(?<!\s)\$/g, (_, expr) => storeMath(expr, false));

    // 3. Fallback: bare LaTeX commands OR bare math exponents (e.g. "\int ax^n dx", "x^(n+1)") without $...$
    if (working.includes('\\') || /\^(?:\{[^{}]+\}|\([^()]+\)|[A-Za-z0-9])/.test(working)) {
        working = working.replace(/\\d?frac\s*\{[^{}]+\}\s*\{[^{}]+\}|\\sqrt(?:\s*\[[^\]]+\])?\s*\{[^{}]+\}|\\(?:int|sum|prod)(?:\s*_(?:\{[^{}]+\}|[A-Za-z0-9]))?(?:\s*\^(?:\{[^{}]+\}|[A-Za-z0-9]))?|\\(?:lim|times|div|pm|leq?|geq?|neq?|approx|equiv|propto|infty|partial|nabla|forall|exists|notin|in|subseteq|subset|supseteq|supset|cup|cap|emptyset|angle|triangle|perp|parallel|leftrightarrow|rightarrow|to|leftarrow|Leftrightarrow|Rightarrow|Leftarrow|alpha|beta|gamma|delta|varepsilon|epsilon|theta|lambda|mu|pi|rho|sigma|varphi|phi|omega|Delta|Theta|Sigma|Omega|Phi)\b|[A-Za-z0-9)\]]+\^(?:\{[^{}]+\}|\([^()]+\)|[A-Za-z0-9])/g, (match) => storeMath(match, false));
    }

    // Escape remaining plain text
    let html = escapeHtml(working);
    html = html.replace(/\u0000ESCAPEDDOLLAR\u0000/g, '$');

    // Inline formatting (**bold**, __underline__, `code`)
    html = html
        .replace(/\*\*([^*\n]+?)\*\*/g, '<strong>$1</strong>')
        .replace(/__([^_\n]+?)__/g, '<u>$1</u>')
        .replace(/`([^`\n]+?)`/g, '<code class="modul-inline-code">$1</code>');

    // Restore math tokens
    html = html.replace(/\u0000MODULMATH(\d+)\u0000/g, (_, idxStr) => mathTokens[Number(idxStr)] ?? '');

    return html;
}

function renderTextBlockHtml(content, mathMode) {
    const lines = String(content ?? '').replace(/\r\n/g, '\n').split('\n');
    const out = [];
    let listItems = [];
    let displayMathBuffer = null;

    const flushList = () => {
        if (listItems.length === 0) return;
        out.push(`<ul class="modul-list">${listItems.map((item) => `<li>${renderInlineRichHtml(item, mathMode)}</li>`).join('')}</ul>`);
        listItems = [];
    };

    for (const rawLine of lines) {
        const trimmed = rawLine.trim();

        // Multi-line display math $$ ... $$ block
        if (displayMathBuffer !== null) {
            if (trimmed.endsWith('$$') && trimmed.length >= 2) {
                displayMathBuffer.push(trimmed.slice(0, -2));
                const expr = displayMathBuffer.join('\n').trim();
                displayMathBuffer = null;
                out.push(`<div class="modul-math-block">${renderLatexSegment(expr, true, mathMode)}</div>`);
            } else {
                displayMathBuffer.push(rawLine);
            }
            continue;
        }

        if (trimmed.startsWith('$$') && !trimmed.slice(2).includes('$$')) {
            flushList();
            displayMathBuffer = [trimmed.slice(2)];
            continue;
        }

        if (trimmed === '') {
            flushList();
            out.push('<div class="modul-spacer"></div>');
            continue;
        }

        // Single-line display math $$...$$
        if (trimmed.startsWith('$$') && trimmed.endsWith('$$') && trimmed.length > 4) {
            flushList();
            const expr = trimmed.slice(2, -2).trim();
            out.push(`<div class="modul-math-block">${renderLatexSegment(expr, true, mathMode)}</div>`);
            continue;
        }

        // Headings (#, ##, ###)
        const headingMatch = trimmed.match(/^(#{1,4})\s+(.+)$/);
        if (headingMatch) {
            flushList();
            out.push(`<div class="modul-subheading">${renderInlineRichHtml(headingMatch[2], mathMode)}</div>`);
            continue;
        }

        // Bullet list (- item or * item)
        const bulletMatch = trimmed.match(/^[-*•]\s+(.+)$/);
        if (bulletMatch) {
            listItems.push(bulletMatch[1]);
            continue;
        }

        flushList();
        out.push(`<div class="modul-line">${renderInlineRichHtml(rawLine, mathMode)}</div>`);
    }

    if (displayMathBuffer !== null) {
        const expr = displayMathBuffer.join('\n').trim();
        out.push(`<div class="modul-math-block">${renderLatexSegment(expr, true, mathMode)}</div>`);
    }

    flushList();
    return out.join('');
}

function renderTableBlockHtml(block, mathMode) {
    const ths = (block.headers || [])
        .map((header, idx) => {
            const align = block.alignments?.[idx] || 'left';
            const cellHtml = renderInlineRichHtml(header, mathMode).replace(/\r?\n/g, '<br/>');
            return `<th style="text-align:${align};">${cellHtml || '&nbsp;'}</th>`;
        })
        .join('');

    const trs = (block.rows || [])
        .map((row) => {
            const tds = (block.headers || [])
                .map((_, idx) => {
                    const align = block.alignments?.[idx] || 'left';
                    const rawCell = row?.[idx] ?? '';
                    const cellHtml = renderInlineRichHtml(rawCell, mathMode).replace(/\r?\n/g, '<br/>');
                    return `<td style="text-align:${align};">${cellHtml || '&nbsp;'}</td>`;
                })
                .join('');
            return `<tr>${tds}</tr>`;
        })
        .join('');

    return `<div class="modul-table-wrap"><table class="modul-table"><thead><tr>${ths}</tr></thead><tbody>${trs}</tbody></table></div>`;
}

export const MATH_SYMBOL_GROUPS = [
    {
        category: 'Dasar & Perbandingan',
        items: [
            { label: '×', insert: '×', title: 'Kali' },
            { label: '÷', insert: '÷', title: 'Bagi' },
            { label: '±', insert: '±', title: 'Plus Minus' },
            { label: '≠', insert: '≠', title: 'Tidak Sama Dengan' },
            { label: '≤', insert: '≤', title: 'Kurang Dari Sama Dengan' },
            { label: '≥', insert: '≥', title: 'Lebih Dari Sama Dengan' },
            { label: '≈', insert: '≈', title: 'Kira-kira Sama Dengan' },
            { label: '°', insert: '°', title: 'Derajat' },
        ],
    },
    {
        category: 'Pangkat, Akar & Pecahan',
        items: [
            { label: 'x²', insert: '²', title: 'Pangkat Dua' },
            { label: 'x³', insert: '³', title: 'Pangkat Tiga' },
            { label: 'xⁿ', insert: '$x^{n}$', title: 'Pangkat n (LaTeX)' },
            { label: 'a/b', insert: '$\\frac{a}{b}$', title: 'Pecahan (LaTeX)' },
            { label: '√x', insert: '$\\sqrt{x}$', title: 'Akar Kuadrat (LaTeX)' },
            { label: 'ⁿ√x', insert: '$\\sqrt[n]{x}$', title: 'Akar Pangkat n (LaTeX)' },
            { label: '½', insert: '½', title: 'Setengah' },
            { label: '¼', insert: '¼', title: 'Seperempat' },
        ],
    },
    {
        category: 'Kalkulus & Aljabar',
        items: [
            { label: '∫', insert: '$\\int f(x)\\,dx$', title: 'Integral Tak Tentu' },
            { label: '∫ₐᵇ', insert: '$\\int_{a}^{b} f(x)\\,dx$', title: 'Integral Tentu' },
            { label: '∑', insert: '$\\sum_{i=1}^{n} x_i$', title: 'Sigma / Penjumlahan' },
            { label: 'lim', insert: '$\\lim_{x \\to 0} f(x)$', title: 'Limit Fungsi' },
            { label: '∞', insert: '∞', title: 'Tak Hingga' },
            { label: 'Δ', insert: 'Δ', title: 'Delta / Selisih' },
            { label: '∂', insert: '∂', title: 'Turunan Parsial' },
        ],
    },
    {
        category: 'Geometri & Himpunan',
        items: [
            { label: '∠', insert: '∠', title: 'Sudut' },
            { label: '△', insert: '△', title: 'Segitiga' },
            { label: '⊥', insert: '⊥', title: 'Tegak Lurus' },
            { label: '∥', insert: '∥', title: 'Sejajar' },
            { label: '∈', insert: '∈', title: 'Anggota Himpunan' },
            { label: '∉', insert: '∉', title: 'Bukan Anggota' },
            { label: '⊂', insert: '⊂', title: 'Himpunan Bagian' },
            { label: '∪', insert: '∪', title: 'Gabungan (Union)' },
            { label: '∩', insert: '∩', title: 'Irisan (Intersection)' },
            { label: '∅', insert: '∅', title: 'Himpunan Kosong' },
            { label: '→', insert: '→', title: 'Panah / Maka' },
            { label: '⇒', insert: '⇒', title: 'Implikasi' },
        ],
    },
    {
        category: 'Huruf Yunani',
        items: [
            { label: 'π', insert: 'π', title: 'Pi' },
            { label: 'α', insert: 'α', title: 'Alpha' },
            { label: 'β', insert: 'β', title: 'Beta' },
            { label: 'γ', insert: 'γ', title: 'Gamma' },
            { label: 'θ', insert: 'θ', title: 'Theta' },
            { label: 'λ', insert: 'λ', title: 'Lambda' },
            { label: 'μ', insert: 'μ', title: 'Mu' },
            { label: 'σ', insert: 'σ', title: 'Sigma' },
            { label: 'ω', insert: 'ω', title: 'Omega Kecil' },
            { label: 'Ω', insert: 'Ω', title: 'Omega Besar / Ohm' },
        ],
    },
];

function sanitizeImageUrl(url) {
    const trimmed = String(url ?? '').trim();
    if (
        trimmed.startsWith('/pembelajaran/perangkat/rpp/images/')
        || trimmed.startsWith('https://')
        || trimmed.startsWith('http://')
        || trimmed.startsWith('data:image/')
    ) {
        return trimmed;
    }
    return '';
}

function renderImageBlockHtml(block) {
    const safeUrl = sanitizeImageUrl(block.src);
    if (!safeUrl) {
        return '';
    }
    const safeAlt = escapeHtml(block.alt || 'Ilustrasi Materi');
    const captionHtml = block.alt
        ? `<figcaption class="modul-image-caption">${safeAlt}</figcaption>`
        : '';
    return `<figure class="modul-image-block"><img src="${escapeHtml(safeUrl)}" alt="${safeAlt}" class="modul-image" />${captionHtml}</figure>`;
}

/**
 * Render an entire Modul Ajar section string (including Markdown tables, images, lists, bold, and LaTeX math)
 * into clean HTML for either live KaTeX preview/print ('katex') or Microsoft Word ('word').
 */
export function renderRichSectionHtml(rawText, options = {}) {
    const mathMode = options.mathMode === 'word' ? 'word' : 'katex';
    const blocks = parseRichBlocks(rawText);

    if (blocks.length === 0) {
        return '<span class="modul-empty">-</span>';
    }

    return blocks
        .map((block) => {
            if (block.type === 'table') {
                return renderTableBlockHtml(block, mathMode);
            }
            if (block.type === 'image') {
                return renderImageBlockHtml(block);
            }
            return renderTextBlockHtml(block.content, mathMode);
        })
        .join('');
}
