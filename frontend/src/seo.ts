import { publicPages } from "./publicPages";

export const origin = "https://mynumico.com";
export const siteSchema = JSON.stringify({
  "@context": "https://schema.org", "@type": "WebSite", name: "Numico", alternateName: "mynumico.com",
  url: origin + "/", inLanguage: "nl-NL",
});

const accountTitles: Record<string, string> = {
  "/weekmail-uit": "Mails uitzetten", "/login": "Inloggen", "/register": "Account aanmaken",
  "/wachtwoord-vergeten": "Wachtwoord vergeten", "/wachtwoord-herstellen": "Nieuw wachtwoord",
};

// Keep the initial HTML and client navigation in sync, including logout/back navigation.
export function updateMetadata(pathname: string) {
  const path = pathname.replace(/\/+$/, "") || "/";
  const page = publicPages.find(entry => entry.path === path);
  if (path !== "/dashboard" && !path.startsWith("/dashboard/")) {
    document.title = (page?.title ?? accountTitles[path] ?? "Pagina niet gevonden") + " | Numico";
  }
  document.head.querySelectorAll("[data-seo]").forEach(node => node.remove());
  if (!page) {
    const robots = document.createElement("meta");
    robots.name = "robots";
    robots.content = "noindex";
    robots.dataset.seo = "";
    document.head.append(robots);
    return;
  }
  const description = document.createElement("meta");
  description.name = "description";
  description.content = page.description;
  description.dataset.seo = "";
  const canonical = document.createElement("link");
  canonical.rel = "canonical";
  canonical.href = origin + page.path;
  canonical.dataset.seo = "";
  document.head.append(description, canonical);
  if (page.path === "/") {
    const schema = document.createElement("script");
    schema.type = "application/ld+json";
    schema.textContent = siteSchema;
    schema.dataset.seo = "";
    document.head.append(schema);
  }
}
