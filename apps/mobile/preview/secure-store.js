/**
 * expo-secure-store for the web screenshot preview only (metro.config.js
 * swaps it in when APP_PREVIEW_WEB=1): the package has no web build, so the
 * preview keeps its pretend session in the tab's sessionStorage. Phones
 * never load this file.
 */
module.exports = {
  async getItemAsync(key) {
    return globalThis.sessionStorage.getItem(key);
  },
  async setItemAsync(key, value) {
    globalThis.sessionStorage.setItem(key, value);
  },
  async deleteItemAsync(key) {
    globalThis.sessionStorage.removeItem(key);
  },
};
