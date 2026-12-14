import { Redirect } from 'expo-router';

/** First launch: choose the company. Login and the field screens come later. */
export default function Index() {
  return <Redirect href="/company" />;
}
