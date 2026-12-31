import { useState } from "react";
import { errorMessage, jsonRequest, money, useAdministrationApi } from "./api";
import type { RuleOffer } from "./api";

// Asks once per vendor whether the category may be filled in from now on; the answer is the user's.
export default function RuleOffers({ offers, onDone }: { offers: RuleOffer[]; onDone: (offer: RuleOffer, notice: string) => void }) {
  const api = useAdministrationApi();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function answer(offer: RuleOffer, yes: boolean) {
    if (busy) return;
    setBusy(true); setError("");
    try {
      if (yes) await api("/rules", jsonRequest("POST", offer));
      else await api("/rules/decline-offer", jsonRequest("POST", { vendor_name: offer.vendor_name }));
      onDone(offer, yes ? `Geregeld. ${offer.vendor_name} krijgt voortaan ${offer.category}. Je past dit aan bij Mijn account, onder Regels.` : `Prima, Numico vraagt het niet meer voor ${offer.vendor_name}.`);
    } catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); }
  }

  if (!offers.length) return null;
  return <section className="dash-card review-group" aria-label="Vaste categorie">
    <ul className="bulk-upload-list">{offers.map(offer => <li key={offer.vendor_name}>
      <span className="bulk-upload-name"><strong>{offer.vendor_name} voortaan altijd {offer.category}?</strong><span className="review-meta">Numico vult dit dan alvast in, voor bonnen tot {money(offer.max_cents)}.</span></span>
      <span className="bulk-upload-actions"><button className="dash-button" disabled={busy} onClick={() => void answer(offer, false)}>Nee</button><button className="dash-button admin-primary" disabled={busy} onClick={() => void answer(offer, true)}>Ja, altijd</button></span>
    </li>)}</ul>
    {error && <p className="admin-warning" role="alert">{error}</p>}
  </section>;
}
