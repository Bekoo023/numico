import Home from "./pages/home";
import Features from "./pages/Features";
import Pricing from "./pages/pricing";
import Privacy from "./pages/Privacy";

// The router, static HTML and sitemap share this allowlist. Account routes stay out.
export const publicPages = [
  {
    path: "/", Page: Home,
    title: "Bonnetjes scannen voor je boekhouding als zzp’er",
    description: "Maak een foto van je bon of upload een pdf. Numico leest de bedragen en btw uit. Jij controleert de gegevens en bewaart de bon bij je uitgaven.",
  },
  {
    path: "/mogelijkheden", Page: Features,
    title: "Bonnen verwerken en bankafschriften importeren",
    description: "Koppel betalingen uit je bankafschrift aan bonnetjes, zie welke bonnen ontbreken en download per kwartaal een overzicht voor je boekhouder.",
  },
  {
    path: "/prijzen", Page: Pricing,
    title: "Prijzen en voorwaarden van de gratis pilot",
    description: "Numico kost € 0 tijdens de pilot. Bekijk welke functies erbij horen en wat er na de pilot gebeurt. Je gaat niet automatisch betalen.",
  },
  {
    path: "/privacy", Page: Privacy,
    title: "Privacyverklaring",
    description: "Lees welke gegevens Numico verwerkt, hoe lang je bonnen en bankgegevens worden bewaard en hoe je je gegevens kunt laten verwijderen.",
  },
] as const;
