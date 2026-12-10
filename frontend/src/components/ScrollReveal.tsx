import { useEffect } from "react";
import { useLocation } from "react-router-dom";

/** Enhance public pages without hiding content or changing their layout. */
export default function ScrollReveal() {
  const { pathname } = useLocation();

  useEffect(() => {
    const preference = window.matchMedia("(prefers-reduced-motion: reduce)");
    if (preference.matches || !("IntersectionObserver" in window)) return;

    const elements = document.querySelectorAll<HTMLElement>(
      ".premium-shell .hero-copy, .premium-shell .product-stage, " +
      ".premium-shell .section-heading, .premium-shell .feature-card, " +
      ".premium-shell .workflow-grid > div:first-child, .premium-shell .step, " +
      ".premium-shell .cta-panel, .premium-shell .price-card, .premium-shell .faq"
    );
    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add("scroll-revealed");
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.08 });

    elements.forEach(element => observer.observe(element));
    const stop = () => {
      if (preference.matches) {
        observer.disconnect();
        elements.forEach(element => element.classList.remove("scroll-revealed"));
      }
    };
    preference.addEventListener("change", stop);
    return () => {
      observer.disconnect();
      preference.removeEventListener("change", stop);
      elements.forEach(element => element.classList.remove("scroll-revealed"));
    };
  }, [pathname]);

  return null;
}
