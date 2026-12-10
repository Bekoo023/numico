import { useState } from "react";
import { useSearchParams } from "react-router-dom";
import { errorMessage, useAdministrationApi } from "./api";

/** Asks unverified users to confirm their e-mail address; never blocks the workspace. */
export default function VerificationNotice({ verified, email }: { verified: boolean; email: string }) {
  const api = useAdministrationApi();
  const [params] = useSearchParams();
  const [state, setState] = useState<"idle" | "sending" | "sent">("idle");
  const [error, setError] = useState("");
  if (verified) return params.get("verificatie") === "gelukt" ? <p className="admin-notice" role="status">Je e-mailadres is bevestigd. Dank je wel!</p> : null;
  async function resend() {
    setState("sending"); setError("");
    try { await api("/email/verification-notification", { method: "POST" }); setState("sent"); }
    catch (cause) { setError(errorMessage(cause)); setState("idle"); }
  }
  return <p className="admin-warning" role="status">
    {state === "sent" ? `We hebben een nieuwe bevestigingslink gestuurd naar ${email}.` : `Bevestig je e-mailadres (${email}) via de link in je mail. Zo kun je je account herstellen als je je wachtwoord vergeet.`}
    {state !== "sent" && <button onClick={() => void resend()} disabled={state === "sending"}>{state === "sending" ? "Versturen…" : "Stuur de link opnieuw"}</button>}
    {error && <> {error}</>}
  </p>;
}
