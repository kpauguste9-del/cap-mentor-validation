import katex from 'katex';
import 'katex/dist/katex.min.css';
import { Fragment, useMemo } from 'react';
import type { ReactNode } from 'react';

const MATH =
    /(\$\$[\s\S]+?\$\$|\\\[[\s\S]+?\\\]|\\\([\s\S]+?\\\)|\$[^$\n]+?\$)/g;

function render(source: string): { html: string; display: boolean } {
    const display = source.startsWith('$$') || source.startsWith('\\[');
    const body = source.startsWith('$$')
        ? source.slice(2, -2)
        : source.startsWith('$')
          ? source.slice(1, -1)
          : source.slice(2, -2);
    return {
        display,
        // trust: false et maxExpand bornent ce qu'un passage peut produire.
        html: katex.renderToString(body.trim(), {
            displayMode: display,
            throwOnError: false,
            trust: false,
            strict: 'ignore',
            maxExpand: 200,
            output: 'htmlAndMathml',
        }),
    };
}

/**
 * Texte de cours avec formules LaTeX rendues par KaTeX.
 * `decorate` transforme les morceaux de texte ordinaire (citations [n]…).
 */
export default function MathText({
    text,
    decorate,
}: {
    text: string;
    decorate?: (plain: string, key: number) => ReactNode;
}) {
    const parts = useMemo(() => text.split(MATH), [text]);
    return (
        <>
            {parts.map((part, i) => {
                if (i % 2 === 0) {
                    return (
                        <Fragment key={i}>
                            {decorate ? decorate(part, i) : part}
                        </Fragment>
                    );
                }
                const { html, display } = render(part);
                return display ? (
                    <span
                        key={i}
                        className="my-2 block overflow-x-auto"
                        dangerouslySetInnerHTML={{ __html: html }}
                    />
                ) : (
                    <span key={i} dangerouslySetInnerHTML={{ __html: html }} />
                );
            })}
        </>
    );
}

/** Passage de cours : tableaux Markdown rendus en tableau, formules par KaTeX. */
export function Passage({ text }: { text: string }) {
    const blocks = text.split(/\n{2,}/);
    return (
        <>
            {blocks.map((block, i) => {
                const lines = block.trim().split('\n');
                if (
                    lines.length >= 2 &&
                    lines.every((l) => l.trim().startsWith('|'))
                ) {
                    const rows = lines
                        .filter((l) => !/^\s*\|?\s*:?-{2,}/.test(l))
                        .map((l) =>
                            l
                                .trim()
                                .replace(/^\||\|$/g, '')
                                .split('|')
                                .map((c) => c.trim()),
                        );
                    return (
                        <span key={i} className="my-2 block overflow-x-auto">
                            <table className="text-xs">
                                <tbody>
                                    {rows.map((cells, r) => (
                                        <tr
                                            key={r}
                                            className={
                                                r === 0 ? 'font-bold' : ''
                                            }
                                        >
                                            {cells.map((cell, c) => (
                                                <td
                                                    key={c}
                                                    className="border border-cap-line px-2 py-1"
                                                >
                                                    <MathText text={cell} />
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </span>
                    );
                }
                return (
                    <span
                        key={i}
                        className="block whitespace-pre-line [&+&]:mt-2"
                    >
                        <MathText text={block} />
                    </span>
                );
            })}
        </>
    );
}
