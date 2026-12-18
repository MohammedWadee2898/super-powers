/**
 * The web app's stand-in for react-native-gesture-handler (metro.config.js,
 * web build only; phones keep the real library). In a browser the app uses
 * taps and scrolling only: HeroUI's swipe gestures (dismissing a toast,
 * dragging a sheet) belong to parts the app does not show. The root view is
 * a plain View, a gesture detector renders its child, and a gesture is a
 * chainable no-op. Any other name is a part that renders its children.
 */
const React = require('react');

/** A gesture: every method returns it again (Gesture.Pan().onUpdate(...).enabled(false) ...). */
const gesture = new Proxy(function gesture() {}, {
  get: (target, key) => (key === 'prototype' ? target.prototype : typeof key === 'symbol' ? undefined : () => gesture),
  apply: () => gesture,
  construct: () => gesture,
});

const passThrough = ({ children }) => children ?? null;

const exported = {
  __esModule: true,
  // The library's root view: a View on the web (looked up on use: react-native may still be loading).
  GestureHandlerRootView: (props) => React.createElement(require('react-native').View, props),
  GestureDetector: passThrough,
  Gesture: gesture,
  State: { UNDETERMINED: 0, FAILED: 1, BEGAN: 2, CANCELLED: 3, ACTIVE: 4, END: 5 },
  Directions: { RIGHT: 1, LEFT: 2, UP: 4, DOWN: 8 },
  gestureHandlerRootHOC: (Component) => Component,
};

module.exports = new Proxy(exported, {
  get: (target, key) => (key in target || typeof key !== 'string' ? target[key] : /^[A-Z]/.test(key) ? passThrough : () => undefined),
});
