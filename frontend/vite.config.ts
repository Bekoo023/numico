import { defineConfig, type Plugin } from 'vite'
import tailwindcss from '@tailwindcss/vite'

// Vercel serves dist/404.html for paths without a rewrite. A copy of the app there shows the
// app's own Dutch "page not found" screen while the response keeps its 404 status.
const notFoundPage = (): Plugin => ({
  name: 'numico-404-page',
  apply: 'build',
  enforce: 'post',
  generateBundle(_options, bundle) {
    const index = bundle['index.html']
    if (index?.type === 'asset') this.emitFile({ type: 'asset', fileName: '404.html', source: index.source })
  },
})

export default defineConfig({
  plugins: [
    tailwindcss(),
    notFoundPage(),
  ],
})
