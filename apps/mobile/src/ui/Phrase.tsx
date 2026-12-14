import type { ReactNode } from 'react';
import { View } from 'react-native';

/** How screens and strings separate the values of one line; the kit shows it as an Arabic comma. */
export const SEPARATOR = ' · ';

/**
 * A line that starts with a number or code (an LTR isolate) would otherwise be
 * laid out left to right as a whole; a right-to-left mark first keeps the
 * Arabic line's order on every platform.
 */
export function rtlLine(text: string): string {
  return text.startsWith('⁦') ? `‏${text}` : text;
}

/** The values of each line of `text` (lines split on \n, values on SEPARATOR). */
export function phraseParts(text: string): string[][] {
  return text.split('\n').map((line) => line.split(SEPARATOR).filter((part) => part.trim() !== ''));
}

/**
 * Text whose values are separated (SEPARATOR) is laid out value by value,
 * each followed by «،» except the last, and wrapping only between values:
 * a value (an isolated number, a code, a name) is never split, and a line
 * never starts with a separator. Read aloud as one phrase. Anything else is
 * drawn by `draw` as it is.
 */
export function Phrase({ text, draw }: { text: string; draw: (text: string, key?: number) => ReactNode }) {
  if (!text.includes(SEPARATOR)) {
    return draw(rtlLine(text));
  }
  const lines = phraseParts(text);
  return (
    <View accessible accessibilityLabel={lines.map((parts) => parts.join('، ')).join('\n')}>
      {lines.map((parts, line) => (
        <View key={line} className="flex-row flex-wrap gap-x-1">
          {parts.map((part, index) => draw(`${rtlLine(part)}${index < parts.length - 1 ? '،' : ''}`, index))}
        </View>
      ))}
    </View>
  );
}
