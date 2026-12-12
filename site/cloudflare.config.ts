import { bindings, defineConfig, defineWorker } from "cf/config";

export default defineConfig({
  worker: defineWorker({
    name: "hareto-ke-site",
    entrypoint: "vinext/server/fetch-handler",
    compatibilityDate: "2026-12-12",
    assets: {
      htmlHandling: "none",
      notFoundHandling: "none",
      runWorkerFirst: ["/*", "!/_next/static/*", "!/*/_next/static/*"],
    },
    env: {
      ASSETS: bindings.assets(),
      // Inquiries. Provisioned on first deploy with this name (see replica/deploy.md).
      DB: bindings.d1({ name: "hareto-ke-db" }),
    },
  }),
});
