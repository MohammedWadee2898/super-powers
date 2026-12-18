/**
 * The web app's stand-in for react-native-reanimated (metro.config.js, web
 * build only; phones keep the real library). The design only fades for
 * 200 ms or less, so in a browser every animation jumps to its end, and
 * about 150 KB (gzipped) less JavaScript is loaded and run on first open.
 *
 * - Shared values stay reactive: a style, prop, derived value or reaction
 *   that read one is computed again when it changes.
 * - An animation is its end value; its callback still runs (so a part that
 *   unmounts after its exit animation still does).
 * - Layout animations (FadeIn, Keyframe, ...) do nothing; any such name is a
 *   chainable no-op, so an unlisted one never breaks a part.
 */
const React = require('react');

const ANIMATION = Symbol('animation');
const KEEP = Symbol('keep');
let reading = null;

class SharedValue {
  constructor(value) {
    this._value = value;
    this._version = 0;
    this._listeners = new Set();
  }

  get value() {
    reading?.add(this);
    return this._value;
  }

  set value(next) {
    const value = settle(next, this._value);
    if (Object.is(value, this._value)) {
      return;
    }
    this._value = value;
    this._version += 1;
    this._listeners.forEach((listener) => listener());
  }

  get() {
    return this.value;
  }

  set(next) {
    this.value = typeof next === 'function' ? next(this._value) : next;
  }

  modify(change) {
    this.value = change ? change(this._value) : this._value;
  }

  addListener(id, listener) {
    const wrapped = () => listener(this._value);
    this._named = this._named ?? new Map();
    this._named.set(id, wrapped);
    this._listeners.add(wrapped);
  }

  removeListener(id) {
    const wrapped = this._named?.get(id);
    this._listeners.delete(wrapped);
    this._named?.delete(id);
  }
}

function animation(to, callbacks = []) {
  return { [ANIMATION]: true, to, callbacks };
}

/** An animation's end (its callbacks run once it is applied), or the value itself. */
function settle(next, current) {
  if (!next || next[ANIMATION] !== true) {
    return next;
  }
  if (next.callbacks.length > 0) {
    queueMicrotask(() => next.callbacks.forEach((callback) => callback?.(true, next.to)));
  }
  return next.to === KEEP ? current : next.to;
}

/** A style or props object with any animation inside replaced by its end. */
function settleDeep(value) {
  if (Array.isArray(value)) {
    return value.map(settleDeep);
  }
  if (value && typeof value === 'object') {
    if (value[ANIMATION] === true) {
      return value.to === KEEP ? undefined : value.to;
    }
    if (value instanceof SharedValue) {
      return value.value;
    }
    const out = {};
    for (const key of Object.keys(value)) {
      out[key] = settleDeep(value[key]);
    }
    return out;
  }
  return value;
}

/** Runs `compute`, and renders the calling part again when a shared value it read changes. */
function useTracked(compute) {
  const [, rerender] = React.useReducer((count) => count + 1, 0);
  const read = new Set();
  const outer = reading;
  reading = read;
  let result;
  try {
    result = compute();
  } finally {
    reading = outer;
  }
  const versions = [...read].map((shared) => [shared, shared._version]);
  React.useEffect(() => {
    versions.forEach(([shared]) => shared._listeners.add(rerender));
    // A change between this render and now is not missed.
    if (versions.some(([shared, version]) => shared._version !== version)) {
      rerender();
    }
    return () => versions.forEach(([shared]) => shared._listeners.delete(rerender));
  });
  return result;
}

function useSharedValue(initial) {
  const ref = React.useRef(null);
  if (ref.current === null) {
    ref.current = new SharedValue(initial);
  }
  return ref.current;
}

function useAnimatedStyle(updater) {
  return settleDeep(useTracked(updater));
}

function useDerivedValue(updater) {
  const shared = useSharedValue(undefined);
  const first = React.useRef(true);
  const value = useTracked(updater);
  if (first.current) {
    shared._value = value;
    first.current = false;
  }
  React.useEffect(() => {
    shared.value = value;
  });
  return shared;
}

const UNSET = Symbol('unset');

function useAnimatedReaction(prepare, react) {
  const previous = React.useRef(UNSET);
  const current = useTracked(prepare);
  React.useEffect(() => {
    if (previous.current === UNSET || !Object.is(current, previous.current)) {
      const before = previous.current === UNSET ? null : previous.current;
      previous.current = current;
      react(current, before);
    }
  });
}

const withTiming = (to, _config, callback) => animation(to, callback ? [callback] : []);
const withSpring = withTiming;
const withDecay = (_config, callback) => animation(KEEP, callback ? [callback] : []);
const withDelay = (_delay, next) => next;
const withClamp = (_config, next) => next;
function withSequence(...steps) {
  const animations = steps.filter((step) => step && step[ANIMATION] === true);
  const last = animations[animations.length - 1];
  return last ? animation(last.to, animations.flatMap((step) => step.callbacks)) : animation(KEEP);
}
function withRepeat(next, repetitions = 2, _reverse, callback) {
  // Repeated for ever: it never finishes, so nothing is called back.
  return repetitions <= 0 ? animation(next?.to ?? KEEP) : animation(next?.to ?? KEEP, [...(next?.callbacks ?? []), ...(callback ? [callback] : [])]);
}

const Extrapolation = { IDENTITY: 'identity', CLAMP: 'clamp', EXTEND: 'extend' };

function interpolate(x, input, output, extrapolation) {
  const left = typeof extrapolation === 'object' ? extrapolation?.extrapolateLeft : extrapolation;
  const right = typeof extrapolation === 'object' ? extrapolation?.extrapolateRight : extrapolation;
  let index = 1;
  while (index < input.length - 1 && x > input[index]) {
    index += 1;
  }
  const [x0, x1, y0, y1] = [input[index - 1], input[index], output[index - 1], output[index]];
  if (x < input[0] && left === Extrapolation.CLAMP) {
    return output[0];
  }
  if (x > input[input.length - 1] && right === Extrapolation.CLAMP) {
    return output[output.length - 1];
  }
  if ((x < input[0] && left === Extrapolation.IDENTITY) || (x > input[input.length - 1] && right === Extrapolation.IDENTITY)) {
    return x;
  }
  return x1 === x0 ? y0 : y0 + ((x - x0) / (x1 - x0)) * (y1 - y0);
}

/** No blending: the output colour at the nearest input point. */
function interpolateColor(x, input, output) {
  let nearest = 0;
  input.forEach((point, index) => {
    if (Math.abs(point - x) < Math.abs(input[nearest] - x)) {
      nearest = index;
    }
  });
  return output[nearest];
}

const identity = (t) => t;
const Easing = {
  linear: identity, ease: identity, quad: identity, cubic: identity, sin: identity, circle: identity, exp: identity, bounce: identity,
  poly: () => identity, back: () => identity, elastic: () => identity, bezier: () => identity, bezierFn: () => identity, steps: () => identity,
  in: (easing) => easing ?? identity, out: (easing) => easing ?? identity, inOut: (easing) => easing ?? identity,
};

/** A layout animation or keyframe: every method returns it again, and it does nothing. */
const layout = new Proxy(function layoutAnimation() {}, {
  get: (target, key) => (key === 'prototype' ? target.prototype : key === Symbol.toPrimitive ? undefined : () => layout),
  apply: () => layout,
  construct: () => layout,
});

function createAnimatedComponent(Component) {
  const Animated = React.forwardRef(function Animated(props, ref) {
    const { entering: _entering, exiting: _exiting, layout: _layout, animatedProps, sharedTransitionTag: _tag, sharedTransitionStyle: _style, ...rest } = props;
    return React.createElement(Component, { ...rest, ...(animatedProps ? settleDeep(animatedProps) : null), style: settleDeep(rest.style), ref });
  });
  Animated.displayName = `Animated(${Component?.displayName ?? Component?.name ?? 'Component'})`;
  return Animated;
}

// React Native's parts are looked up on first use: this module can be loaded while react-native
// itself is still loading (an import cycle through the styling layer), when they are not there yet.
const made = {};
const lazyPart = (name) => () => (made[name] = made[name] ?? createAnimatedComponent(require('react-native')[name]));
const Animated = { createAnimatedComponent };
for (const name of ['View', 'Text', 'Image', 'ScrollView', 'FlatList']) {
  Object.defineProperty(Animated, name, { get: lazyPart(name), enumerable: true });
}

const exported = {
  __esModule: true,
  default: Animated,
  createAnimatedComponent,
  useSharedValue,
  useAnimatedStyle,
  useAnimatedProps: useAnimatedStyle,
  useDerivedValue,
  useAnimatedReaction,
  useAnimatedRef: () => React.useRef(null),
  useAnimatedScrollHandler: (handlers) => (event) => (typeof handlers === 'function' ? handlers : handlers?.onScroll)?.(event?.nativeEvent ?? event),
  useComposedEventHandler: (handlers) => (event) => handlers.forEach((handler) => handler?.(event)),
  useEvent: (handler) => handler,
  useHandler: () => ({ context: {}, doDependenciesDiffer: false, useWeb: true }),
  useReducedMotion: () => true,
  useFrameCallback: () => ({ setActive() {}, isActive: false, callbackId: -1 }),
  useScrollViewOffset: () => useSharedValue(0),
  useScrollOffset: () => useSharedValue(0),
  useAnimatedKeyboard: () => ({ height: useSharedValue(0), state: useSharedValue(0) }),
  makeMutable: (value) => new SharedValue(value),
  isSharedValue: (value) => value instanceof SharedValue,
  cancelAnimation() {},
  measure: () => null,
  scrollTo() {},
  setGestureState() {},
  runOnJS: (fn) => fn,
  runOnUI: (fn) => fn,
  withTiming,
  withSpring,
  withDecay,
  withDelay,
  withClamp,
  withSequence,
  withRepeat,
  interpolate,
  interpolateColor,
  Extrapolation,
  Extrapolate: Extrapolation,
  Easing,
  ReduceMotion: { System: 'system', Always: 'always', Never: 'never' },
  Keyframe: layout,
};

// Any other capitalised name is a layout animation (FadeIn, SlideInDown, LinearTransition, ...).
module.exports = new Proxy(exported, {
  get: (target, key) => (key in target || typeof key !== 'string' ? target[key] : key in Animated ? Animated[key] : /^[A-Z]/.test(key) ? layout : undefined),
});
