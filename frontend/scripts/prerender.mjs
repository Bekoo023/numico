import assert from "node:assert/strict";
import { access, readFile, writeFile } from "node:fs/promises";
import { build } from "vite";

// Only the generated HTML goes to dist. No server runtime is needed on Vercel.
await build({
  configFile: false,
  esbuild: { jsx: "automatic" },
  build: {
    ssr: "src/prerender.tsx",
    outDir: "node_modules/.tmp/numico-ssr",
    copyPublicDir: false,
    rollupOptions: { output: { entryFileNames: "pages.mjs" } },
  },
});
const { pages } = await import("../node_modules/.tmp/numico-ssr/pages.mjs");
const template = await readFile("dist/index.html", "utf8");
const { rewrites } = JSON.parse(await readFile("vercel.json", "utf8"));
const save = (file, html) => writeFile("dist/" + file, html);
const title = "<title>Numico</title>";
const root = '<div id="root"></div>';
assert.ok(template.includes(title) && template.includes(root), "Vite HTML template changed");

const app = template.replace(title, title + '<meta data-seo name="robots" content="noindex">');
await save("app.html", app);
await save("404.html", app);
await access("dist/og.png");
const urls = [];
for (const { path, url, head, body } of pages) {
  const file = path === "/" ? "index.html" : path.slice(1) + ".html";
  if (path !== "/") assert.equal(rewrites.find(rule => rule.source === path)?.destination, "/" + file);
  const html = template.replace(title, () => head).replace(root, () => '<div id="root">' + body + '</div>');
  assert.match(html, /<title>[^<]+ \| Numico<\/title>/, path);
  assert.equal(html.match(/<h1\b/g)?.length, 1, path);
  assert.equal(html.match(/rel="canonical"/g)?.length, 1, path);
  assert.ok(html.includes('href="' + url + '"') && !html.includes("noindex"), path);
  assert.ok(html.includes('name="description"') && html.includes('href="/mogelijkheden"'), path);
  assert.ok(html.includes('property="og:image" content="' + new URL("/og.png", url).href + '"'), path);
  if (path === "/") {
    const schema = html.match(/<script[^>]*type="application\/ld\+json"[^>]*>(.*?)<\/script>/)?.[1];
    assert.equal(JSON.parse(schema).url, url);
  }
  await save(file, html);
  urls.push(url);
}
assert.deepEqual(urls.map(url => new URL(url).pathname).sort(), ["/", "/bonnen-aanleveren-boekhouder", "/bonnen-digitaal-bewaren", "/bonnetjes-scannen-zzp", "/mogelijkheden", "/prijzen", "/privacy"]);
for (const { source, destination } of rewrites) {
  if (!pages.some(page => page.path === source)) assert.equal(destination, "/app.html", source);
}
const sitemap = urls.map(url => "  <url><loc>" + url + "</loc></url>").join("\n");
await save("sitemap.xml", '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + sitemap + "\n</urlset>\n");
await save("robots.txt", "User-agent: *\nAllow: /\n\nSitemap: " + new URL("/sitemap.xml", urls[0]).href + "\n");
console.log("Verified public pages, canonical URLs, private rewrites and sitemap:", urls);
