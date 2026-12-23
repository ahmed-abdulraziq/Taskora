import { Redirect } from 'expo-router';

/**
 * Where the browser sign-in comes back to. askBrowser reads the answer;
 * Android also opens it as a screen, which only has to step aside.
 */
export default function SignedIn() {
    return <Redirect href="/" />;
}
