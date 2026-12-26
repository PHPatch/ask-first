// Serves one site's files unchanged. Other websites' agents must be able to read them.
export default {
  poweredByHeader: false,
  headers: async () => [{ source: "/(.*)", headers: [
    { key: "Access-Control-Allow-Origin", value: "*" },
    { key: "X-Content-Type-Options", value: "nosniff" },
    { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  ] }],
};
