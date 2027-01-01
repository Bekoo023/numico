import { renderToStaticMarkup } from "react-dom/server";
import { Route, Routes, StaticRouter } from "react-router-dom";
import { AuthProvider } from "./context/AuthContext";
import Layout from "./components/layout";
import { publicPages } from "./publicPages";
import { origin, siteSchema } from "./seo";

export const pages = publicPages.map(({ path, Page, title, description }) => ({
  path,
  url: origin + path,
  head: renderToStaticMarkup(<>
    <title>{title + " | Numico"}</title>
    <meta data-seo="" name="description" content={description} />
    <link data-seo="" rel="canonical" href={origin + path} />
    {/* Link previews read only the initial HTML, so client navigation leaves these alone. */}
    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="Numico" />
    <meta property="og:locale" content="nl_NL" />
    <meta property="og:title" content={title} />
    <meta property="og:description" content={description} />
    <meta property="og:url" content={origin + path} />
    <meta property="og:image" content={origin + "/og.png"} />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    <meta property="og:image:alt" content="Numico: je bonnen en uitgaven bij elkaar" />
    <meta name="twitter:card" content="summary_large_image" />
    {path === "/" && <script data-seo="" type="application/ld+json">{siteSchema}</script>}
  </>),
  body: renderToStaticMarkup(
    <AuthProvider>
      <StaticRouter location={path}>
        <Routes><Route element={<Layout />}><Route path={path} element={<Page />} /></Route></Routes>
      </StaticRouter>
    </AuthProvider>
  ),
}));
