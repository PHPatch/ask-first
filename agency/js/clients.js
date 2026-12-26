// The demo agency's clients. The names are invented; the plugins and versions are real.
export const CLIENTS = [
  { id: "bakery", name: "Example Bakery", contact: "Updates on Tuesday nights", plugins: [
    { plugin: "wp-rocket", name: "WP Rocket", installed: "3.24.1" },
    { plugin: "redirection", name: "Redirection", installed: "5.0" },
    { plugin: "contact-form-7", name: "Contact Form 7", installed: "5.3.1" },
  ] },
  { id: "dental", name: "Example Dental", contact: "Updates any evening", plugins: [
    { plugin: "two-factor-authentication", name: "Two Factor Authentication", installed: "1.14.0" },
    { plugin: "ninja-forms", name: "Ninja Forms", installed: "3.15.3" },
  ] },
  { id: "bikes", name: "Example Bikes", contact: "Ask before changing the shop", plugins: [
    { plugin: "woocommerce", name: "WooCommerce", installed: "8.0.0" },
    { plugin: "disable-comments", name: "Disable Comments", installed: "1.0.3" },
    { plugin: "elementor", name: "Elementor", installed: "4.4.4" },
  ] },
];

/** The client a text names, by full name or by its own word ("the bakery"), or null. */
export function clientNamedIn(text) {
  const words = new Set(String(text).toLowerCase().split(/[^\p{L}\p{N}]+/u));
  return CLIENTS.find((c) => String(text).toLowerCase().includes(c.name.toLowerCase()) || words.has(c.id)) ?? null;
}
