import { useEffect, useMemo, useRef, useState } from "react";
import type { ReactNode } from "react";
import { Check, Plus } from "lucide-react";
import { Link } from "react-router-dom";
import { errorMessage, jsonRequest, money, UPLOAD_TYPES, useAdministrationApi } from "./api";
import type { Receipt, RuleOffer } from "./api";
import { buildQueue } from "./questionQueue";
import type { Question, QuestionData } from "./questionQueue";
import type { ReviewReason } from "./ReviewList";

type Answer = { done: string[]; text: string; offers?: RuleOffer[]; undo?: () => Promise<unknown> };
type Props = {
  revision: number; offers: RuleOffer[]; uploading: boolean;
  onOffers: (offers: RuleOffer[]) => void; onOfferDone: (offer: RuleOffer) => void;
  onOpen: (receipt: Receipt, reasons: ReviewReason[]) => void; onOpenId: (id: number) => void;
  onUpload: (file: File | undefined) => void; onChanged: () => void;
};

const day = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "long" });
const vendor = (receipt: { vendor: string | null; original_name: string }) => receipt.vendor || receipt.original_name;
const isPhoto = (receipt: Receipt) => receipt.mime.startsWith("image/");
const NOTHING: ReadonlySet<string> = new Set();

function Facts({ rows }: { rows: [string, ReactNode][] }) {
  return <dl className="question-facts">{rows.map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>;
}

// The photo next to the question, so a "yes" is an answer about the receipt and not about the reading.
function ReceiptPhoto({ receipt, onOpen }: { receipt: Receipt; onOpen: () => void }) {
  const api = useAdministrationApi();
  const [url, setUrl] = useState<string | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    let created: string | null = null;
    void api(`/receipts/${receipt.id}/file`, { signal: controller.signal }).then(response => response.blob()).then(blob => {
      if (!controller.signal.aborted) { created = URL.createObjectURL(blob); setUrl(created); }
    }).catch(() => undefined); // The question works without the photo; the editor reports why it is missing.
    return () => { controller.abort(); if (created) URL.revokeObjectURL(created); };
  }, [api, receipt.id]);
  return <button type="button" className="question-photo" onClick={onOpen} aria-label="Bon groter bekijken">{url && <img src={url} alt="" />}</button>;
}

/** One question at a time about receipts and payments. Nothing counts before the user answers. */
export default function Questions({ revision, offers, uploading, onOffers, onOfferDone, onOpen, onOpenId, onUpload, onChanged }: Props) {
  const api = useAdministrationApi();
  const file = useRef<HTMLInputElement>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const answered = useRef(false);
  const [attempt, setAttempt] = useState(0);
  const requestKey = `${revision}:${attempt}`;
  const [loaded, setLoaded] = useState<{ key: string; data: QuestionData } | null>(null);
  const [failed, setFailed] = useState<string | null>(null);
  const [done, setDone] = useState(NOTHING);
  const [later, setLater] = useState(NOTHING);
  const [shown, setShown] = useState<string | null>(null);
  // An undone question comes back with the next fetch and then goes first.
  const [undone, setUndone] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [last, setLast] = useState<{ text: string; undo?: () => Promise<unknown>; key: string } | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    let timer: ReturnType<typeof setTimeout>;
    async function load() {
      try {
        const [review, matches, missing] = await Promise.all(["/review-items", "/matches", "/missing-receipts"]
          .map(path => api(path, { signal: controller.signal }).then(response => response.json())));
        if (controller.signal.aborted) return;
        setLoaded({ key: requestKey, data: { review, matches, missing } });
        // Fetched after the last answer, so the server knows better than this screen what is still open.
        setDone(NOTHING); setFailed(null);
        if (review.processing) timer = setTimeout(() => void load(), 15000);
      } catch { if (!controller.signal.aborted) setFailed(requestKey); }
    }
    // Someone answering quickly gets the next question at once; fetching waits until they pause.
    timer = setTimeout(() => void load(), answered.current ? 900 : 0);
    answered.current = false;
    return () => { controller.abort(); clearTimeout(timer); };
  }, [api, requestKey]);

  const data = loaded?.data;
  const queue = useMemo(() => data ? buildQueue(data, offers, done) : [], [data, offers, done]);
  const open = queue.filter(question => !later.has(question.key));
  // A receipt that finishes reading must not replace the question under someone's finger.
  const question = open.find(item => item.key === undone) ?? open.find(item => item.key === shown) ?? open[0];
  if (question && question.key !== shown) setShown(question.key);

  const questionKey = question?.key;
  const moveFocus = useRef(false);
  useEffect(() => {
    if (moveFocus.current) heading.current?.focus({ preventScroll: true });
    moveFocus.current = false;
  }, [questionKey]);

  async function answer(key: string, action: () => Promise<Answer>) {
    if (busy) return;
    setBusy(true); setError(""); setLast(null); setUndone(null);
    try {
      const result = await action();
      moveFocus.current = true;
      setDone(current => new Set([...current, ...result.done]));
      setLast({ text: result.text, undo: result.undo, key });
      if (result.offers?.length) onOffers(result.offers);
      answered.current = true;
    } catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); onChanged(); }
  }

  async function undo() {
    if (busy || !last?.undo) return;
    setBusy(true); setError("");
    try { await last.undo(); setUndone(last.key); moveFocus.current = true; setLast(null); }
    catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); onChanged(); }
  }

  const openReceipt = (receipt: Receipt, reasons: ReviewReason[]) => { setLast(null); onOpen(receipt, reasons); };
  const post = (path: string, body?: unknown) => api(path, body === undefined ? { method: "POST" } : jsonRequest("POST", body));

  const approve = (item: Extract<Question, { kind: "ready" }>) => answer(item.key, async () => {
    const result = await (await post("/review-items/approve", { items: [{ id: item.receipt.id, token: item.approval.token }] })).json();
    if (!result.approved.length) throw new Error("Er is intussen iets veranderd aan deze bon. Kijk hem opnieuw na.");
    const payment = data?.matches.suggestions.find(suggestion => suggestion.id === item.approval.payment?.match_id)?.transaction.id;
    return {
      done: [item.key, ...(result.linked ? [`linked:${item.receipt.id}`, ...(payment ? [`payment:${payment}`] : [])] : [])],
      text: `${vendor(item.receipt)} is goedgekeurd${result.linked ? " en aan de betaling gekoppeld" : ""}.`, offers: result.rule_offers,
      undo: () => post(`/receipts/${item.receipt.id}/undo`, { reason: "mistake" }),
    };
  });
  const link = (key: string, option: Extract<Question, { kind: "match" }>["options"][number]) => answer(key, async () => {
    await post(`/matches/${option.id}/accept`);
    return { done: [`linked:${option.receipt.id}`, `payment:${option.transaction.id}`], text: `${vendor(option.receipt)} is aan de betaling gekoppeld.` };
  });
  const noPayment = (item: Extract<Question, { kind: "match" }>) => answer(item.key, async () => {
    for (const option of item.options) await post(`/matches/${option.id}/reject`);
    return { done: item.options.map(option => `match:${option.id}`), text: "Duidelijk. Numico stelt dit niet meer voor." };
  });
  const noReceipt = (item: Extract<Question, { kind: "missing" }>, scope: "once" | "always") => answer(item.key, async () => {
    const path = `/bank-transactions/${item.payment.id}/no-receipt`, name = item.payment.counterparty_name;
    await api(path, jsonRequest("PUT", { scope }));
    return {
      done: [item.key, ...(scope === "always" && name ? [`name:${name}`] : [])],
      text: scope === "always" ? `Bij ${name} vraagt Numico niet meer om een bon.` : "Deze betaling heeft geen bon nodig.",
      undo: () => api(path, jsonRequest("PUT", { scope: null })),
    };
  });
  const rule = (item: Extract<Question, { kind: "rule" }>, yes: boolean) => answer(item.key, async () => {
    if (yes) await post("/rules", item.offer);
    else await post("/rules/decline-offer", { vendor_name: item.offer.vendor_name });
    onOfferDone(item.offer);
    return { done: [], text: yes ? `${item.offer.vendor_name} krijgt voortaan ${item.offer.category}. Je past dit aan bij Mijn account, onder Regels.` : `Numico vraagt dit niet meer voor ${item.offer.vendor_name}.` };
  });

  const primary = (label: string, onClick: () => void) => <button className="dash-button admin-primary" disabled={busy} onClick={onClick}>{busy ? "Bezig…" : label}</button>;
  const secondary = (label: string, onClick: () => void) => <button className="dash-button" disabled={busy} onClick={onClick}>{label}</button>;

  function parts(item: Question): { title: string; body?: ReactNode; actions: ReactNode; photo?: Receipt; open?: () => void } {
    if (item.kind === "rule") return {
      title: `${item.offer.vendor_name} voortaan altijd bij ${item.offer.category}?`,
      body: <p>Numico vult dit dan alvast in, voor bonnen tot {money(item.offer.max_cents)}.</p>,
      actions: <>{primary("Ja, altijd", () => void rule(item, true))}{secondary("Nee", () => void rule(item, false))}</>,
    };
    if (item.kind === "ready") {
      const { receipt, reasons, approval } = item, currency = receipt.currency ?? "EUR";
      const edit = () => openReceipt(receipt, reasons);
      return {
        title: `Klopt deze bon van ${vendor(receipt)}?`, photo: receipt, open: edit,
        body: <Facts rows={[["Totaal", money(receipt.total_cents, currency)], ["Btw", money(receipt.vat_cents, currency)], ["Datum", receipt.receipt_date ? day(receipt.receipt_date) : "—"], ["Categorie", approval.category + (approval.from_rule ? " (jouw regel)" : "")],
          ...(approval.payment ? [["Betaling", `${approval.payment.counterparty_name || "Afschrijving"}, ${day(approval.payment.booked_on)}`] as [string, string]] : [])]} />,
        actions: <>{primary("Ja, klopt", () => void approve(item))}{secondary("Nee, aanpassen", edit)}{!isPhoto(receipt) && <button className="admin-text-button" disabled={busy} onClick={edit}>Bekijk de bon</button>}</>,
      };
    }
    if (item.kind === "attention") {
      const { receipt, reasons } = item, code = reasons[0]?.code;
      const edit = () => openReceipt(receipt, reasons);
      const related = reasons.find(reason => reason.related_id)?.related_id;
      return {
        title: code === "failed" || code === "waiting" ? "Vul je deze bon even aan?" : code === "possible_duplicate" ? `Is deze bon van ${vendor(receipt)} dubbel?` : `Kijk je deze bon van ${vendor(receipt)} na?`,
        photo: receipt, open: edit,
        body: <>{reasons.map(reason => <p key={reason.code}>{reason.detail}</p>)}
          <Facts rows={[["Totaal", receipt.currency ? money(receipt.total_cents, receipt.currency) : "Ontbreekt"], ["Datum", receipt.receipt_date ? day(receipt.receipt_date) : "Ontbreekt"]]} /></>,
        actions: <>{primary("Bon nakijken", edit)}{related && secondary(`Bon #${related} bekijken`, () => onOpenId(related))}</>,
      };
    }
    if (item.kind === "match") {
      const { receipt } = item.options[0];
      const single = item.options.length === 1 ? item.options[0] : null;
      const facts: [string, ReactNode][] = [["Bon", `${vendor(receipt)}, ${day(receipt.receipt_date)}`], ["Bedrag", money(receipt.total_cents, receipt.currency)]];
      return {
        title: single ? "Hoort deze bon bij deze betaling?" : "Welke betaling hoort bij deze bon?",
        body: <><Facts rows={single ? [...facts, ["Betaling", `${single.transaction.counterparty_name || "Afschrijving"}, ${day(single.transaction.booked_on)}`]] : facts} />
          {single ? single.transaction.description && <p className="question-description">{single.transaction.description}</p>
            : <ul className="question-options">{item.options.map(option => <li key={option.id}><button disabled={busy} onClick={() => void link(item.key, option)}><strong>{option.transaction.counterparty_name || "Afschrijving"}, {day(option.transaction.booked_on)}</strong><span>Kies deze</span>{option.transaction.description && <small>{option.transaction.description}</small>}</button></li>)}</ul>}</>,
        actions: <>{single && primary("Ja, koppelen", () => void link(item.key, single))}{secondary(single ? "Nee" : "Geen van deze", () => void noPayment(item))}</>,
      };
    }
    const { payment } = item;
    return {
      title: payment.counterparty_name ? `Heb je een bon van ${payment.counterparty_name}?` : "Heb je een bon van deze betaling?",
      body: <><Facts rows={[["Betaald", money(-payment.amount_cents, payment.currency)], ["Datum", day(payment.booked_on)]]} />{payment.description && <p className="question-description">{payment.description}</p>}</>,
      actions: <><button className="dash-button admin-primary" disabled={busy || uploading} onClick={() => file.current?.click()}><Plus size={16} />{uploading ? "Bezig…" : "Bon toevoegen"}</button>
        {secondary("Niet nodig", () => void noReceipt(item, "once"))}{payment.counterparty_name && secondary("Nooit nodig bij deze naam", () => void noReceipt(item, "always"))}</>,
    };
  }

  const retry = failed === requestKey && <p className="admin-warning" role="alert">Je vragen konden niet worden opgehaald. <button onClick={() => setAttempt(value => value + 1)}>Opnieuw proberen</button></p>;
  if (!data) return retry || <section className="question-quiet" aria-label="Vragen" aria-busy="true"><p role="status">Vragen ophalen…</p></section>;

  const reading = data.review.processing ? `${data.review.processing} ${data.review.processing === 1 ? "bon wordt" : "bonnen worden"} nog uitgelezen.` : "";
  const count = open.length + Math.max(0, data.missing.total - data.missing.items.length);
  const readyCount = open.filter(item => item.kind === "ready").length;
  const content = question && parts(question);
  const photo = content?.photo && isPhoto(content.photo) ? content.photo : undefined;

  return <section className="questions" aria-label="Vragen" aria-busy={busy}>
    {retry}
    {question && content ? <div key={question.key} className={"dash-card question" + (photo ? " has-photo" : "")}>
      <div className="question-text">
        <p className="question-count">{count}{data.review.truncated ? "+" : ""} {count === 1 ? "vraag" : "vragen"}{reading && ` · ${reading}`}</p>
        <h2 ref={heading} tabIndex={-1}>{content.title}</h2>
        {content.body}
        {error && <p className="admin-warning" role="alert">{error}</p>}
        <div className="question-actions">{content.actions}<button className="admin-text-button" disabled={busy} onClick={() => { moveFocus.current = true; setError(""); setLast(null); setUndone(null); setLater(current => new Set([...current, question.key])); }}>Later</button></div>
        {question.kind === "ready" && readyCount > 2 && <Link className="admin-text-button" to="/dashboard/controleren">Of keur {readyCount} bonnen in één keer goed</Link>}
      </div>
      {photo && content.open && <ReceiptPhoto receipt={photo} onOpen={content.open} />}
    </div> : <div className="question-quiet">
      {error && <p className="admin-warning" role="alert">{error}</p>}
      <p role="status">{loaded.key !== requestKey && failed !== requestKey ? "Even kijken of er nog iets is…" : queue.length ? `${queue.length} ${queue.length === 1 ? "vraag" : "vragen"} voor later.` : reading || <><Check size={18} aria-hidden="true" />Je bent bij met je bonnen.</>}</p>
      {queue.length > 0 && <button className="admin-text-button" onClick={() => setLater(NOTHING)}>Toch nu doen</button>}
    </div>}
    {last && <p className="question-last" role="status">{last.text}{last.undo && <button className="admin-text-button" disabled={busy} onClick={() => void undo()}>Ongedaan maken</button>}</p>}
    <input className="admin-sr-only" type="file" tabIndex={-1} ref={file} accept={UPLOAD_TYPES.join(",")} aria-label="Bon kiezen" onChange={event => { const chosen = event.target.files?.[0]; event.target.value = ""; setLast(null); onUpload(chosen); }} />
  </section>;
}
