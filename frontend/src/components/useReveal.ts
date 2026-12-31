import { useEffect } from "react";

/** Lets [data-reveal] elements that start below the fold rise into view once. */
export function useReveal(page: string) {
  useEffect(() => {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const waiting = Array.from(document.querySelectorAll<HTMLElement>("[data-reveal]"))
      .filter(element => element.getBoundingClientRect().top > window.innerHeight * .9);
    waiting.forEach(element => element.classList.add("is-waiting"));
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      entry.target.classList.remove("is-waiting");
      observer.unobserve(entry.target);
    }), { rootMargin: "0px 0px -8% 0px" });
    waiting.forEach(element => observer.observe(element));
    return () => { observer.disconnect(); waiting.forEach(element => element.classList.remove("is-waiting")); };
  }, [page]);
}
