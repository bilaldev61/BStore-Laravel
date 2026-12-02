import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    // The browser suite addresses :5173 by name. Without strictPort a busy port would
    // silently move the dev server and the run would measure nothing (or the wrong app).
    strictPort: true,
  },
  preview: {
    // The Core Web Vitals and Lighthouse runs address :4173 by name, for the same reason
    // as above: measuring a port nobody built is worse than failing loudly.
    port: 4173,
    strictPort: true,
  },
})
