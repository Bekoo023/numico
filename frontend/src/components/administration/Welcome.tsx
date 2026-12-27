import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowRight, Check, X } from "lucide-react";
import { useAdministrationApi } from "./api";

type Steps = { receipt: boolean; confirmed: boolean; bank: boolean; inbox: boolean | null };

// The first steps of a new user. It disappears when everything is done or when the user hides it.
export default function Welcome({ userId, name, refresh }: { userId: number; name: string; refresh: number }) {
  const api = useAdministrationApi();
  const storageKey = `numico-welcome-hidden-${userId}`;
  const [hidden, setHidden] = useState(() => { try { return localStorage.getItem(storageKey) === "1"; } catch { return false; } });
  const [steps, setSteps] = useState<Steps | null>(null);

  useEffect(() => {
    if (hidden) return;
    const controller = new AbortController();
    // Only a help card: when it cannot load, the overview works without it.
    void api("/welcome", { signal: controller.signal }).then(response => response.json())
      .then(result => { if (!controller.signal.aborted) setSteps(result.steps); }).catch(() => undefined);
    return () => controller.abort();
  }, [api, hidden, refresh]);

  if (hidden || !steps) return null;
  const items = [
    { done: steps.receipt, title: "Voeg je eerste bon toe", text: "Maak een foto of kies een pdf. Numico leest de leverancier, datum, bedragen en btw uit.", to: "/dashboard/upload", action: "Bon toevoegen" },
    { done: steps.confirmed, title: "Keur je bon goed", text: "Kloppen de gegevens? Pas na jouw goedkeuring telt een bon mee.", to: "/dashboard/controleren", action: "Bon controleren" },
    { done: steps.bank, title: "Importeer je bankafschrift", text: "Dan ziet Numico van welke betalingen nog een bon mist. Werkt met ING, Rabobank, ABN AMRO en Revolut.", to: "/dashboard/bank", action: "Naar Bank" },
    ...(steps.inbox === null ? [] : [{ done: steps.inbox, title: "Maak je eigen Numico-adres", text: "Stuur facturen uit je mail voortaan gewoon door. Die hoef je dan niet meer te uploaden.", to: "/dashboard/upload", action: "Adres maken" }]),
  ];
  const next = items.findIndex(item => !item.done);
  if (next < 0) return null;
  const done = items.filter(item => item.done).length;

  return <details className="overview-details"><summary>Eerste stappen</summary><section className="dash-card welcome-card" aria-label="Aan de slag">
    <div className="dash-section-heading"><div><h2>{done ? `Goed bezig, ${name}` : `Welkom bij Numico, ${name}`}</h2><p className="dash-muted">{done ? `${done} van de ${items.length} stappen gedaan.` : `In ${items.length} stappen loopt je administratie. Begin met één bon.`}</p></div>
      <button className="admin-text-button" onClick={() => { try { localStorage.setItem(storageKey, "1"); } catch { /* Hidden for this visit only. */ } setHidden(true); }}><X size={14} aria-hidden="true" />Verbergen</button></div>
    <ol className="welcome-steps">{items.map((item, index) => <li key={item.title} className={item.done ? "is-complete" : index === next ? "is-current" : ""}>
      <span className="welcome-number" aria-hidden="true">{item.done ? <Check size={15} /> : index + 1}</span>
      <div><strong>{item.title}{item.done && <span className="admin-sr-only"> (gedaan)</span>}</strong>{!item.done && <p>{item.text}</p>}</div>
      {index === next ? <Link to={item.to} className="dash-button admin-primary">{item.action}<ArrowRight size={15} /></Link> : !item.done && <Link to={item.to} className="admin-text-button">{item.action}</Link>}
    </li>)}</ol>
  </section></details>;
}
