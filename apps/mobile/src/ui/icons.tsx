import Svg, { Circle, Path, Rect } from 'react-native-svg';

export type IconName = 'home' | 'wallet' | 'gauge' | 'users' | 'box' | 'more' | 'cloud' | 'cloudOff' | 'upload' | 'backspace';

/** The kit's few line icons (24dp, 2px stroke), drawn in the colour given. */
export function Icon({ name, color, size = 24 }: { name: IconName; color: string; size?: number }) {
  const stroke = { stroke: color, strokeWidth: 2, fill: 'none', strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const };
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" accessible={false}>
      {name === 'home' ? <Path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z" {...stroke} /> : null}
      {name === 'wallet' ? (
        <>
          <Rect x={3} y={6} width={18} height={14} rx={3} {...stroke} />
          <Path d="M16 13h2M3 10h18" {...stroke} />
        </>
      ) : null}
      {name === 'gauge' ? <Path d="M4 18a8 8 0 1 1 16 0M12 18l4-6" {...stroke} /> : null}
      {name === 'users' ? (
        <>
          <Circle cx={9} cy={8} r={3.5} {...stroke} />
          <Path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.6-4.8-4-5.6" {...stroke} />
        </>
      ) : null}
      {name === 'box' ? <Path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5zM3 7.5l9 4.5 9-4.5M12 12v9" {...stroke} /> : null}
      {name === 'more' ? (
        <>
          <Circle cx={5} cy={12} r={1.5} fill={color} />
          <Circle cx={12} cy={12} r={1.5} fill={color} />
          <Circle cx={19} cy={12} r={1.5} fill={color} />
        </>
      ) : null}
      {name === 'cloud' ? <Path d="M7 18h10a4 4 0 0 0 .5-8A6 6 0 0 0 6 9.5 4.3 4.3 0 0 0 7 18z" {...stroke} /> : null}
      {name === 'cloudOff' ? <Path d="M3 3l18 18M8.5 6.3A6 6 0 0 1 17.5 10a4 4 0 0 1 2.3 7M17 18H7a4.3 4.3 0 0 1-1-8.5" {...stroke} /> : null}
      {name === 'upload' ? <Path d="M12 16V4M7 9l5-5 5 5M4 20h16" {...stroke} /> : null}
      {name === 'backspace' ? <Path d="M21 6H8l-5 6 5 6h13zM12 9.5l5 5M17 9.5l-5 5" {...stroke} /> : null}
    </Svg>
  );
}
