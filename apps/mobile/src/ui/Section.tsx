import { Card } from 'heroui-native/card';
import type { ReactNode } from 'react';

import { tokens } from './tokens';

/** A group of related content on a raised surface. */
export function Section({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <Card className="rounded-2xl border border-line">
      {title ? (
        <Card.Header>
          <Card.Title accessibilityRole="header" className={tokens.text.title}>{title}</Card.Title>
        </Card.Header>
      ) : null}
      <Card.Body className="gap-3">{children}</Card.Body>
    </Card>
  );
}
