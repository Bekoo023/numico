import { Link } from "react-router-dom";
import { ArrowRight, FileText, Landmark, FolderDown, MessageCircle } from "lucide-react";

const features = [
  { title: "Bonnen vastleggen", icon: FileText, text: "Maak een foto of kies bestanden. Numico leest de datum, leverancier, bedragen en btw uit. Jij controleert wat meetelt." },
  { title: "Betalingen koppelen", icon: Landmark, text: "Importeer een afschrift, koppel betalingen aan bonnen en zie welke nog ontbreken.", detail: "CSV: Revolut, ING en Rabobank. TXT (.TAB): ABN AMRO. Geen directe bankkoppeling." },
  { title: "Kwartaalpakket downloaden", icon: FolderDown, text: "Geef je boekhouder de gecontroleerde bonnen, originele bestanden en een overzicht van de btw in één ZIP." },
  { title: "Een vraag stellen", icon: MessageCircle, text: "Vraag bijvoorbeeld hoeveel je deze maand hebt uitgegeven of hoeveel bonnen nog openstaan." },
];

export default function Features() {
  return <section className="section container public-subpage features-page">
    <header className="public-page-heading"><h1>Mogelijkheden</h1></header>
    <ul className="capability-list">{features.map(({ title, icon: Icon, text, detail }) => <li key={title}>
      <Icon size={22} aria-hidden="true" />
      <div><h2>{title}</h2><p>{text}</p>{detail && <p className="capability-detail">{detail}</p>}</div>
    </li>)}</ul>
    <Link className="text-link" to="/demo">Probeer de demo <ArrowRight size={17} aria-hidden="true" /></Link>
  </section>;
}
