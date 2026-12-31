import { useId, useRef } from "react";
import { CircleHelp, X } from "lucide-react";

const help: Record<string, readonly string[]> = {
  "/dashboard": [
    "Bovenaan stelt Numico één vraag tegelijk. Na je antwoord komt de volgende. Met ‘Later’ sla je een vraag over; die zie je de volgende keer weer.",
    "Pas als je een bon goedkeurt, telt hij mee. Klik je verkeerd, kies dan ‘Ongedaan maken’ of open de bon opnieuw.",
    "De bedragen tellen alleen gecontroleerde bonnen in de gekozen periode. Met ‘Exporteren’ download je die bonnen met de originele bestanden.",
    "De btw op je bonnen is niet automatisch aftrekbaar.",
  ],
  "/dashboard/upload": [
    "Kies bestanden, maak een foto of sleep bonnen naar het uploadvak. Gebruik één bon per bestand.",
    "Numico leest je bon uit. Controleer de gegevens en bevestig de bon.",
    "Zie je ‘Bonnen mailen’? Dan kun je ook pdf’s en foto’s naar je eigen Numico-adres sturen.",
  ],
  "/dashboard/controleren": [
    "Hier staan alle open bonnen bij elkaar. Bonnen zonder bijzonderheden keur je in één keer goed.",
    "Open een bon, kijk wat aandacht vraagt en verbeter het zo nodig. Bevestig de bon om hem mee te tellen in je cijfers.",
  ],
  "/dashboard/bonnetjes": [
    "Klik op een leverancier om de bon en het origineel te openen.",
    "‘Exporteren’ downloadt gecontroleerde bonnen in de gekozen periode. Je zoekopdracht en statusfilter tellen niet mee voor deze export.",
    "Het kwartaalpakket bevat gecontroleerde bonnen, btw en wat nog ontbreekt.",
  ],
  "/dashboard/bank": [
    "Download een afschrift bij je bank. Je ziet een voorbeeld voordat je importeert. Eerder geïmporteerde betalingen worden overgeslagen.",
    "Koppelvoorstellen gebruiken hetzelfde bedrag en dezelfde valuta, van 5 dagen vóór tot 35 dagen na de bondatum.",
    "Bij ‘Missende bonnen’ kun je een bon toevoegen of aangeven dat er geen nodig is.",
  ],
  "/dashboard/regels": [
    "Een regel vult voor nieuwe bonnen van een leverancier de categorie alvast in. Je controleert en bevestigt zelf.",
    "Je kunt een regel zelf maken of een voorstel uit eerdere bonnen overnemen.",
    "Zet je voorstellen uit? Categorie- en koppelvoorstellen stoppen. Bonnen uitlezen en zelf bevestigen blijft werken.",
  ],
  "/dashboard/assistent": [
    "Vraag bijvoorbeeld wat je hebt uitgegeven of hoeveel bonnen nog openstaan. Kies zo nodig een periode.",
    "Je ziet de laatste 50 berichten. Eerdere berichten blijven opgeslagen.",
    "Laat fiscale keuzes controleren door je boekhouder.",
  ],
  "/dashboard/account": [
    "Wijzig je persoonlijke of bedrijfsgegevens en kies ‘Wijzigingen opslaan’.",
    "Met ‘Mails van Numico’ kies je of je op vrijdag een overzicht van openstaande taken krijgt en na elk kwartaal een seintje over je kwartaalpakket, als er iets klaarstaat.",
  ],
};

export default function DashboardHelp({ path, title }: { path: string; title: string }) {
  const panel = useRef<HTMLDialogElement>(null);
  const titleId = useId();
  const lines = help[path];
  if (!lines) return null;

  return <>
    <button className="dash-icon-button" type="button" aria-label={`Hulp bij ${title}`} title={`Hulp bij ${title}`} aria-haspopup="dialog" onClick={() => panel.current?.showModal()}>
      <CircleHelp size={20} aria-hidden="true" />
    </button>
    <dialog className="dash-help" ref={panel} aria-labelledby={titleId}>
      <div className="dash-help-heading">
        <h2 id={titleId}>Hulp bij {title}</h2>
        <form method="dialog"><button className="dash-icon-button" aria-label="Hulp sluiten"><X size={18} aria-hidden="true" /></button></form>
      </div>
      {lines.map(line => <p key={line}>{line}</p>)}
    </dialog>
  </>;
}
