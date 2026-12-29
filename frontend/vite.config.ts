import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
  ],
  server: {
    // Also for phones and computers in the same network.
    host: true,
    allowedHosts: ['.local'],
  },
  test: {
    environment: 'jsdom',
  },
})
