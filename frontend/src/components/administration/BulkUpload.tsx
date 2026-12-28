import { useCallback, useEffect, useRef, useState } from "react";
import { RefreshCw } from "lucide-react";
import { Link } from "react-router-dom";
import { useAuth } from "../../context/AuthContext";
import { errorMessage, ReceiptUploadUnconfirmed, useAdministrationApi } from "./api";
import type { Receipt } from "./api";
import ReceiptStatus from "./ReceiptStatus";

export const BATCH_LIMIT = 20;
const PARALLEL_UPLOADS = 3;
const ACCEPTED_TYPES = ["image/jpeg", "image/png", "image/webp", "application/pdf"];

type LocalState = "waiting" | "uploading" | "duplicate" | "rejected" | "lost" | "error" | "unconfirmed";
type ItemState = LocalState | Receipt["status"];
type BatchItem = { key: string; name: string; state: ItemState; receiptId?: number; error?: string };
type StoredBatch = { id: string; items: BatchItem[] };

const localLabels: Record<LocalState, string> = {
  waiting: "Wacht op versturen", uploading: "Versturen…", duplicate: "Staat al in je administratie",
  rejected: "Niet geüpload", lost: "Niet verstuurd", error: "Upload mislukt", unconfirmed: "Opslag niet bevestigd",
};
const isActive = (state: ItemState) => state === "waiting" || state === "uploading" || state === "processing";
const needsAction = (state: ItemState) => ["failed", "error", "rejected", "lost", "uploaded", "unconfirmed"].includes(state);

function loadBatch(key: string): StoredBatch | null {
  try {
    const stored = JSON.parse(localStorage.getItem(key) || "null") as StoredBatch | null;
    if (!stored?.id || !Array.isArray(stored.items)) return null;
    // Files that had not reached the server are gone after a reload: the browser cannot resend them.
    return { id: stored.id, items: stored.items.map(item => {
      if (item.state === "uploading") return { ...item, state: "unconfirmed", error: undefined };
      if (item.state === "waiting") return { ...item, state: "lost", error: "Kies dit bestand opnieuw om het te uploaden." };
      return item;
    }) };
  } catch { return null; }
}

/**
 * Upload list for several receipts at once: at most three uploads run in parallel, each file
 * shows its own status and can be retried, and the list survives a page reload.
 */
export default function BulkUpload({ files, nonce, uploadLimit, uploadLimitLabel, onOpen, onChanged }: {
  files: File[]; nonce: number; uploadLimit: number; uploadLimitLabel: string;
  onOpen: (receiptId: number) => void; onChanged: () => void;
}) {
  const api = useAdministrationApi();
  const { user } = useAuth();
  const storageKey = `numico:upload-batch:${user?.id ?? "anonymous"}`;
  const [batch, setBatch] = useState<StoredBatch | null>(() => loadBatch(storageKey));
  const [notice, setNotice] = useState("");
  const batchRef = useRef(batch);
  const fileRefs = useRef(new Map<string, File>());
  const queue = useRef<string[]>([]);
  const active = useRef(0);
  const handledNonce = useRef(0);
  batchRef.current = batch;

  const update = useCallback((key: string, changes: Partial<BatchItem>) => {
    setBatch(current => current && { ...current, items: current.items.map(item => item.key === key ? { ...item, ...changes } : item) });
  }, []);

  useEffect(() => {
    if (batch) localStorage.setItem(storageKey, JSON.stringify(batch)); else localStorage.removeItem(storageKey);
  }, [batch, storageKey]);

  const uploadOne = useCallback(async (key: string) => {
    const file = fileRefs.current.get(key);
    const batchId = batchRef.current?.id;
    if (!file || !batchId) { update(key, { state: "lost", error: "Kies dit bestand opnieuw om het te uploaden." }); return; }
    update(key, { state: "uploading", error: undefined });
    try {
      const body = new FormData(); body.append("file", file); body.append("batch_id", batchId);
      const response = await api("/receipts", { method: "POST", body });
      const result = await response.json().catch(() => { throw new ReceiptUploadUnconfirmed(); });
      if (!Number.isSafeInteger(result?.receipt?.id) || typeof result?.receipt?.status !== "string") {
        throw new ReceiptUploadUnconfirmed();
      }
      update(key, result.duplicate
        ? { state: "duplicate", receiptId: result.receipt.id }
        : { state: result.receipt.status, receiptId: result.receipt.id, error: result.receipt.error ?? undefined });
      fileRefs.current.delete(key);
      onChanged();
    } catch (error) {
      if (error instanceof ReceiptUploadUnconfirmed) {
        fileRefs.current.delete(key);
        update(key, { state: "unconfirmed", error: undefined });
      } else {
        update(key, { state: "error", error: errorMessage(error) });
      }
    }
  }, [api, onChanged, update]);

  const pump = useCallback(() => {
    while (active.current < PARALLEL_UPLOADS && queue.current.length) {
      const key = queue.current.shift()!;
      active.current++;
      void uploadOne(key).finally(() => { active.current--; pump(); });
    }
  }, [uploadOne]);

  // New files from the upload area: start a fresh list once the previous one is finished.
  useEffect(() => {
    if (!nonce || handledNonce.current === nonce) return;
    handledNonce.current = nonce;
    const current = batchRef.current;
    const continuing = current && current.items.some(item => isActive(item.state));
    const base: StoredBatch = continuing ? current : { id: crypto.randomUUID(), items: [] };
    const room = BATCH_LIMIT - base.items.filter(item => item.receiptId && item.state !== "duplicate").length - base.items.filter(item => item.state === "waiting" || item.state === "uploading").length;
    const accepted = files.slice(0, Math.max(0, room));
    setNotice(files.length > accepted.length ? `Je kunt maximaal ${BATCH_LIMIT} bonnen tegelijk uploaden. ${files.length - accepted.length} bestand(en) zijn niet toegevoegd; upload die daarna.` : "");
    const added: BatchItem[] = accepted.map(file => {
      const key = crypto.randomUUID();
      const reason = !ACCEPTED_TYPES.includes(file.type) ? "Kies een JPG, PNG, WebP of PDF."
        : file.size === 0 ? "Dit bestand is leeg."
        : file.size > uploadLimit ? `Dit bestand is groter dan ${uploadLimitLabel} MB.` : "";
      if (!reason) { fileRefs.current.set(key, file); queue.current.push(key); }
      return { key, name: file.name || "bestand", state: reason ? "rejected" : "waiting", error: reason || undefined };
    });
    const next = { ...base, items: [...base.items, ...added] };
    batchRef.current = next;
    setBatch(next);
    pump();
  }, [nonce, files, uploadLimit, uploadLimitLabel, pump]);

  // Follow the background extraction of this batch, also after a reload.
  const processing = batch?.items.some(item => item.state === "processing" && item.receiptId) ?? false;
  useEffect(() => {
    if (!processing || !batch) return;
    let stopped = false;
    const poll = async () => {
      try {
        const result = await (await api(`/receipts/batches/${batch.id}`)).json() as { receipts: Pick<Receipt, "id" | "status" | "error">[] };
        if (stopped) return;
        const byId = new Map(result.receipts.map(receipt => [receipt.id, receipt]));
        let changed = false;
        setBatch(current => current && { ...current, items: current.items.map(item => {
          const receipt = item.receiptId && item.state !== "duplicate" ? byId.get(item.receiptId) : undefined;
          if (!receipt || receipt.status === item.state) return item;
          changed = true;
          return { ...item, state: receipt.status, error: receipt.error ?? undefined };
        }) });
        if (changed) onChanged();
      } catch { /* A missed poll is retried on the next tick. */ }
    };
    const timer = window.setInterval(() => void poll(), 3000);
    void poll();
    return () => { stopped = true; window.clearInterval(timer); };
  }, [api, batch?.id, processing, onChanged]); // eslint-disable-line react-hooks/exhaustive-deps

  async function retry(item: BatchItem) {
    if (fileRefs.current.has(item.key) && (item.state === "error" || item.state === "lost")) {
      queue.current.push(item.key); pump(); return;
    }
    if (!item.receiptId) return;
    update(item.key, { state: "processing", error: undefined });
    try {
      const response = await api(`/receipts/${item.receiptId}/extract`, { method: "POST" });
      const result = await response.json();
      update(item.key, { state: result.receipt.status, error: result.receipt.error ?? undefined });
      onChanged();
    } catch (error) { update(item.key, { state: "failed", error: errorMessage(error) }); }
  }

  if (!batch?.items.length) return notice ? <p className="admin-warning" role="alert">{notice}</p> : null;
  const count = (test: (state: ItemState) => boolean) => batch.items.filter(item => test(item.state)).length;
  const busy = count(isActive);
  const parts = [
    `${count(state => state === "review" || state === "confirmed")} klaar voor controle`,
    busy ? `${busy} bezig` : "",
    count(state => state === "duplicate") ? `${count(state => state === "duplicate")} dubbel` : "",
    count(needsAction) ? `${count(needsAction)} vragen aandacht` : "",
  ].filter(Boolean);

  return <section className="dash-card bulk-upload" aria-label="Uploadoverzicht">
    <div className="dash-section-heading"><div><h2>{busy ? "Je bonnen worden verwerkt" : "Upload klaar"}</h2><p className="dash-muted" aria-live="polite">{parts.join(" · ")}</p></div>
      {!busy && <button className="dash-button" onClick={() => { setBatch(null); setNotice(""); }}>Lijst wissen</button>}</div>
    {notice && <p className="admin-warning" role="alert">{notice}</p>}
    <ul className="bulk-upload-list">{batch.items.map(item => {
      const local = item.state in localLabels;
      const canRetry = (["error", "lost"].includes(item.state) && fileRefs.current.has(item.key)) || (Boolean(item.receiptId) && (item.state === "failed" || item.state === "uploaded"));
      return <li key={item.key}>
        <span className="bulk-upload-name">{item.name}</span>
        {local ? <span className={`admin-status ${["rejected", "lost", "error", "unconfirmed"].includes(item.state) ? "failed" : item.state === "uploading" ? "processing" : ""}`}><span aria-hidden="true">●</span> {localLabels[item.state as LocalState]}</span> : <ReceiptStatus status={item.state as Receipt["status"]} />}
        <span className="bulk-upload-actions">
          {item.receiptId && !isActive(item.state) && <button className="dash-button" onClick={() => onOpen(item.receiptId!)}>{item.state === "duplicate" ? "Bestaande bon openen" : "Openen"}</button>}
          {canRetry && <button className="dash-button" onClick={() => void retry(item)}><RefreshCw size={14} />Opnieuw</button>}
        </span>
        {item.state === "unconfirmed"
          ? <small className="bulk-upload-error">Kijk eerst bij {busy ? "Bonnetjes" : <Link className="admin-text-button" to="/dashboard/bonnetjes">Bonnetjes</Link>} voordat je dit bestand opnieuw uploadt.</small>
          : item.error && <small className="bulk-upload-error">{item.error}</small>}
      </li>;
    })}</ul>
  </section>;
}
