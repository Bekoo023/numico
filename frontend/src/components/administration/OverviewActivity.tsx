import { useEffect, useState } from "react";
import { ArrowRight, Check } from "lucide-react";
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

  return <section className="dash-card overview-work" aria-labelledby="overview-work-title">
    <h2 id="overview-work-title">Nog doen</h2>
    {!current && <p className="dash-muted" role="status">Bonnen ophalen…</p>}
    {current?.failed && <p className="admin-warning" role="alert">Kon de bonnen niet ophalen. <button onClick={() => setAttempt(n => n + 1)}>Opnieuw proberen</button></p>}
    {data && <>
      {data.total > 0 && <div className="overview-work-row">
        {first
          ? <button className="dash-button" onClick={() => onOpen(first)}>{data.total}{data.truncated ? "+" : ""} {data.total === 1 ? "bon" : "bonnen"} controleren <ArrowRight size={16} aria-hidden="true" /></button>
          : <Link className="dash-button" to="/dashboard/controleren">Bonnen controleren <ArrowRight size={16} aria-hidden="true" /></Link>}
        {data.total > 1 && <Link className="admin-text-button" to="/dashboard/controleren">Bekijk alle</Link>}
      </div>}
      {data.processing > 0 && <p className="dash-muted" role="status">{data.processing} {data.processing === 1 ? "bon wordt" : "bonnen worden"} uitgelezen.</p>}
      {!data.processing && !data.total && <p className="overview-work-done" role="status"><Check size={17} aria-hidden="true" /> Je bent bij met je bonnen.</p>}
    </>}
  </section>;
}
