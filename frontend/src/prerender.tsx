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
