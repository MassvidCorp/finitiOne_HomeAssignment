interface ImportMetaEnv {
  /** Base path of the API. The dev server proxies it to nginx. */
  readonly VITE_API_URL: string;
  /** Identifies this app to the API. Public by design: it ships in the bundle. */
  readonly VITE_API_KEY: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
