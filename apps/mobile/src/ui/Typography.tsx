import { Typography } from 'heroui-native';
import type { ReactNode } from 'react';

/** The screen's title. */
export function Heading({ children }: { children: ReactNode }) {
  return <Typography.Heading type="h2">{children}</Typography.Heading>;
}

/** Body copy; `muted` for secondary lines. */
export function BodyText({ children, muted = false }: { children: ReactNode; muted?: boolean }) {
  return <Typography.Paragraph color={muted ? 'muted' : 'default'}>{children}</Typography.Paragraph>;
}
