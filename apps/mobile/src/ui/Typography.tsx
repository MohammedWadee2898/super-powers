import { Typography } from 'heroui-native';
import type { ReactNode } from 'react';

/** The screen's title. */
export function Heading({ children }: { children: ReactNode }) {
  return (
    <Typography.Heading type="h2" accessibilityRole="header">
      {children}
    </Typography.Heading>
  );
}

/** A section's title. */
export function Subheading({ children }: { children: ReactNode }) {
  return (
    <Typography.Heading type="h4" accessibilityRole="header">
      {children}
    </Typography.Heading>
  );
}

/** Body copy; `muted` for secondary lines, `small` for details. */
export function BodyText({ children, muted = false, small = false }: { children: ReactNode; muted?: boolean; small?: boolean }) {
  return (
    <Typography.Paragraph type={small ? 'body-sm' : 'body'} color={muted ? 'muted' : 'default'}>
      {children}
    </Typography.Paragraph>
  );
}
