import { useEffect, useRef, useState } from "react";
import { ArrowUpRight, Send } from "lucide-react";
import { errorMessage, jsonRequest, useAdministrationApi } from "./api";
import type { Message } from "./api";
import AssistantText from "./AssistantText";
import PeriodFilter from "./PeriodFilter";

function displayDate(date: string) {
  return new Date(date + "T12:00:00").toLocaleDateString("nl-NL", { day: "numeric", month: "short", year: "numeric" });
}

export default function AdministrationChat({ from, to, onPeriodChange }: { from: string; to: string; onPeriodChange: (from: string, to: string) => void }) {
  const api = useAdministrationApi();
  const invalidPeriod = Boolean(from && to && from > to);
  const periodLabel = from && to ? displayDate(from) + " – " + displayDate(to) : from ? "Vanaf " + displayDate(from) : to ? "Tot en met " + displayDate(to) : null;
  const [messages, setMessages] = useState<Message[]>([]);
  const [question, setQuestion] = useState("");
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [hasOlder, setHasOlder] = useState(false);
  const [error, setError] = useState("");
  const [retry, setRetry] = useState(0);
  const log = useRef<HTMLDivElement>(null);
  const followLatest = useRef(true);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError("");
    void api("/administration/chat", { signal: controller.signal }).then(response => response.json()).then(data => {
      if (!controller.signal.aborted) { setMessages(data.messages); setHasOlder(data.has_older); }
    }).catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [api, retry]);
  useEffect(() => { if (log.current && followLatest.current) log.current.scrollTop = log.current.scrollHeight; }, [messages, busy]);
  async function send(text = question) {
    if (busy || !text.trim() || loading || invalidPeriod) return;
    setQuestion(text);
    followLatest.current = true;
    setBusy(true); setError("");
    try {
      const response = await api("/administration/chat", jsonRequest("POST", { message: text.trim(), from: from || null, to: to || null }));
      const data = await response.json();
      setMessages(previous => [...previous, ...data.messages]); setQuestion("");
    } catch (error) { setError(errorMessage(error)); } finally { setBusy(false); }
  }
  return <section className="dash-card admin-chat" id="assistant" aria-label="Assistent">
    <div className="admin-chat-log" ref={log} onScroll={event => { const element = event.currentTarget; followLatest.current = element.scrollHeight - element.scrollTop - element.clientHeight < 100; }} role="log" aria-label="Gesprek met administratie-assistent" aria-live="polite">
      {loading && <p className="dash-muted">Gesprek ophalen…</p>}
      {hasOlder && <p className="dash-muted">Je ziet de laatste 50 berichten. Oudere berichten blijven opgeslagen.</p>}
      {!loading && !messages.length && <div className="admin-chat-welcome"><div>{["Welke bonnetjes moet ik nog controleren?", "Wat zijn mijn grootste uitgaven?"].map(text => <button key={text} onClick={() => void send(text)} disabled={busy || loading || invalidPeriod} className="admin-suggestion">{text}<ArrowUpRight size={14} /></button>)}</div></div>}
      {messages.map(message => <article key={message.id} className={`admin-message ${message.role}`}><strong>{message.role === "user" ? "Jij" : "Numico"}</strong><div className="admin-message-text">{message.role === "assistant" ? <AssistantText text={message.content} /> : message.content}</div>{!!message.sources?.length && <div className="admin-sources">{message.sources.filter(source => source.url.startsWith("https://")).map(source => <a href={source.url} target="_blank" rel="noopener noreferrer" key={source.url}>{source.title}<ArrowUpRight size={12} /></a>)}</div>}</article>)}
      {busy && <p className="admin-thinking" role="status">Antwoord ophalen…</p>}
    </div>
    {error && <p className="admin-warning" role="alert">{error} {!messages.length && <button type="button" onClick={() => setRetry(value => value + 1)}>Gesprek opnieuw laden</button>}</p>}
    <div className="admin-chat-compose">
      <details className="admin-chat-filter">
        <summary>{periodLabel ? "Periode: " + periodLabel : "Periode kiezen"}</summary>
        <PeriodFilter from={from} to={to} onChange={onPeriodChange} />
        {invalidPeriod && <p className="admin-warning" role="alert">Kies een einddatum op of na de begindatum.</p>}
      </details>
    <form className="admin-chat-form" onSubmit={event => { event.preventDefault(); void send(); }}><label className="admin-sr-only" htmlFor="assistant-question">Je vraag aan de assistent</label><textarea id="assistant-question" rows={2} value={question} maxLength={4000} disabled={busy} onChange={e => setQuestion(e.target.value)} onKeyDown={event => { if (event.key === "Enter" && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); void send(); } }} placeholder="Vraag iets over je bonnen…" /><button aria-label="Vraag versturen" className="dash-button admin-primary" type="submit" disabled={busy || loading || invalidPeriod || !question.trim()}><Send size={16} /><span>{busy ? "Bezig…" : "Versturen"}</span></button></form>
      <p className="admin-footnote">Laat fiscale keuzes controleren door je boekhouder.</p>
    </div>
  </section>;
}
