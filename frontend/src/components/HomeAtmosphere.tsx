import { Component, lazy, Suspense, useEffect, useState } from "react";
import type { ReactNode } from "react";

const ThreeScene = lazy(() => import("../assets/ThreeScene"));

class AtmosphereBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() { return { failed: true }; }
  render() { return this.state.failed ? null : this.props.children; }
}

export default function HomeAtmosphere() {
  const [enabled, setEnabled] = useState(false);
  useEffect(() => {
    const media = window.matchMedia("(prefers-reduced-motion: no-preference)");
    const update = () => setEnabled(media.matches);
    update();
    media.addEventListener("change", update);
    return () => media.removeEventListener("change", update);
  }, []);

  return <>
    <div className="home-starfield" />
    {enabled && <AtmosphereBoundary><Suspense fallback={null}><ThreeScene /></Suspense></AtmosphereBoundary>}
  </>;
}
