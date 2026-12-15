/**
 * The web app's stand-in for react-native-worklets (metro.config.js, web build
 * only): with no UI thread in a browser, scheduling a function runs it now.
 * Any other name is a function that returns what it is given.
 */
const runNow = (fn, ...args) => fn(...args);

const exported = {
  __esModule: true,
  scheduleOnRN: runNow,
  scheduleOnUI: runNow,
  runOnJS: (fn) => fn,
  runOnUI: (fn) => fn,
  runOnUIAsync: async (fn, ...args) => fn(...args),
  isRNRuntime: () => true,
  isUIRuntime: () => false,
  isWorkletFunction: () => false,
};

module.exports = new Proxy(exported, {
  get: (target, key) => (key in target || typeof key !== 'string' ? target[key] : (value) => value),
});
