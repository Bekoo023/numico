import { Component, lazy, Suspense } from "react";
import type { ReactNode } from "react";

const ReceiptScene = lazy(() => import("../assets/ReceiptScene"));

// The page works without the scene, so a failed download or WebGL error leaves a plain background.
class BackdropBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() { return { failed: true }; }
  render() { return this.state.failed ? null : this.props.children; }
}

export default function ReceiptBackdrop({ story }: { story: boolean }) {
  return <div className={`receipt-backdrop${story ? " is-story" : ""}`} aria-hidden="true">
    <BackdropBoundary><Suspense fallback={null}><ReceiptScene key={String(story)} story={story} /></Suspense></BackdropBoundary>
  </div>;
}
