import type { ReactNode } from "react";

// Render links and emphasis as React elements; never insert model-provided HTML.
function InlineText({ text }: { text: string }) {
  const pattern = /\[([^\]\n]+)\]\((https:\/\/[^\s)]+)\)|\*\*([^*\n]+)\*\*/g;
  const nodes: ReactNode[] = [];
  let start = 0;
  for (const match of text.matchAll(pattern)) {
    const index = match.index ?? 0;
    nodes.push(text.slice(start, index));
    if (match[1] && match[2]) {
      nodes.push(<a key={index} href={match[2]} target="_blank" rel="noopener noreferrer">{match[1]}</a>);
    } else {
      nodes.push(<strong key={index}>{match[3]}</strong>);
    }
    start = index + match[0].length;
  }
  nodes.push(text.slice(start));
  return <>{nodes}</>;
}

export default function AssistantText({ text }: { text: string }) {
  const lines = text.split("\n");
  const blocks: ReactNode[] = [];
  const cells = (line: string) => line.trim().replace(/^\|/, "").replace(/\|$/, "").split("|").map(cell => cell.trim());
  for (let i = 0; i < lines.length;) {
    if (!lines[i].trim()) { i++; continue; }
    const key = i;
    if (lines[i].includes("|") && i + 1 < lines.length && cells(lines[i + 1]).every(cell => /^:?-{3,}:?$/.test(cell))) {
      const headings = cells(lines[i]); i += 2;
      const rows: string[][] = [];
      while (i < lines.length && lines[i].includes("|")) rows.push(cells(lines[i++]));
      blocks.push(<div className="assistant-table-wrap" tabIndex={0} role="region" aria-label="Tabel in antwoord" key={key}><table><thead><tr>{headings.map((cell, index) => <th key={index} scope="col"><InlineText text={cell} /></th>)}</tr></thead><tbody>{rows.map((row, index) => <tr key={index}>{row.map((cell, column) => <td key={column}><InlineText text={cell} /></td>)}</tr>)}</tbody></table></div>);
    } else if (/^\s*([-*]|\d+\.)\s+/.test(lines[i])) {
      const ordered = /^\s*\d+\./.test(lines[i]);
      const pattern = ordered ? /^\s*\d+\.\s+/ : /^\s*[-*]\s+/;
      const items: string[] = [];
      while (i < lines.length && pattern.test(lines[i])) items.push(lines[i++].replace(pattern, ""));
      const List = ordered ? "ol" : "ul";
      blocks.push(<List key={key}>{items.map((item, index) => <li key={index}><InlineText text={item} /></li>)}</List>);
    } else if (/^#{1,6}\s/.test(lines[i])) {
      blocks.push(<p key={key}><strong><InlineText text={lines[i++].replace(/^#{1,6}\s+/, "")} /></strong></p>);
    } else {
      blocks.push(<p key={key}><InlineText text={lines[i++]} /></p>);
    }
  }
  return <div className="assistant-rich-text">{blocks}</div>;
}
