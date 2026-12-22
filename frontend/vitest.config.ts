import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [vue()],
  test: {
    environment: 'jsdom',
    globals: true,
    include: ['src/**/*.spec.ts'],
    coverage: {
      provider: 'v8',
      reporter: ['text', 'html', 'lcov'],
      include: ['src/stores/**/*.ts', 'src/services/**/*.ts', 'src/db/**/*.ts'],
      exclude: ['src/**/*.spec.ts', 'src/main.ts', 'src/sw.ts'],
      thresholds: {
        lines: 95,
        functions: 95,
        statements: 95,
      },
    },
  },
})
