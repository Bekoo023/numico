import { useEffect, useState } from "react";
import { Check } from "lucide-react";
import { Link } from "react-router-dom";
import { useAdministrationApi } from "./api";
import type { ReviewResponse } from "./ReviewList";

type Item = ReviewResponse["groups"][number]["items"][number];

export default function OverviewActivity({ revision, onOpen }: { revision: number; onOpen: (item: Item) => void }) {
  const api = useAdministrationApi();
  const [attempt, setAttempt] = useState(0);
  const [result, setResult] = useState<{ key: string; data?: ReviewResponse; failed?: boolean }>();
  const key = `${revision}:${attempt}`;
  const current = result?.key === key ? result : undefined;
  const data = current?.data;
  const first = data?.groups.find(group => group.items.length > 0)?.items[0];

  useEffect(() => {
    const controller = new AbortController();
    let next: ReturnType<typeof setTimeout>;
    async function load() {
      try {
        const response = await api("/review-items", { signal: controller.signal });
        const data: ReviewResponse = await response.json();
        if (controller.signal.aborted) return;
        setResult({ key, data });
        if (data.processing) next = setTimeout(() => void load(), 15000);
      } catch {
        if (!controller.signal.aborted) setResult({ key, failed: true });
      }
    }
    void load();
    return () => { controller.abort(); clearTimeout(next); };
  }, [api, key]);

  if (current?.failed) return <p className="admin-warning" role="alert">Kon de bonnen niet ophalen. <button onClick={() => setAttempt(n => n + 1)}>Opnieuw proberen</button></p>;
  const reading = data?.processing ? `${data.processing} ${data.processing === 1 ? "bon wordt" : "bonnen worden"} uitgelezen.` : "";
  return <section className={`overview-work${data?.total ? " has-work" : ""}`} aria-label="Nog doen" aria-busy={!data}>
    {!data ? <p role="status">Bonnen ophalen…</p> : data.total > 0 ? <>
      <div><h2>{data.total}{data.truncated ? "+" : ""} {data.total === 1 ? "bon" : "bonnen"} om te controleren</h2>{reading && <p role="status">{reading}</p>}</div>
      {data.total > 1 && <Link className="overview-work-all" to="/dashboard/controleren">Bekijk alle</Link>}
      {first
        ? <button className="dash-button" onClick={() => onOpen(first)}>Nu controleren</button>
        : <Link className="dash-button" to="/dashboard/controleren">Nu controleren</Link>}
    </> : <p role="status">{reading || <><Check size={18} aria-hidden="true" />Je bent bij met je bonnen.</>}</p>}
  </section>;
}
