import { useEffect, useRef, useState } from "react";
import { Link, Navigate, useLocation } from "react-router-dom";
import SignupLink from "../components/SignupLink";
import { SIGNUPS_OPEN } from "../components/administration/api";
import { amount, sampleReceipts, totalOf } from "../assets/sampleReceipts";
import "./home.css";

const steps = [
  { title: "Maak een foto", text: "Of kies een pdf. Je kunt twintig bonnen tegelijk uploaden." },
  { title: "Kijk hem na", text: "Numico vult leverancier, totaal en btw in. Klopt er iets niet, dan pas je het aan." },
  { title: "Klaar", text: "Je bon staat in je administratie, met het origineel erbij." },
];
const booked = [0, 3, 7, 1, 4, 11].map(index => sampleReceipts[index]);
const shopName = (name: string) => name.toLowerCase().replace(/(^|\s)\S/g, letter => letter.toUpperCase());

/** Example expenses that are ticked off one by one while the list scrolls into view. */
function CheckedList() {
  const list = useRef<HTMLUListElement>(null);
  const [checked, setChecked] = useState(0);

  useEffect(() => {
    let frame = 0;
    const update = () => {
      frame = 0;
      const line = window.innerHeight * .68;
      setChecked(Array.from(list.current?.children ?? []).filter(row => row.getBoundingClientRect().top < line).length);
    };
    const request = () => { if (!frame) frame = requestAnimationFrame(update); };
    update();
    window.addEventListener("scroll", request, { passive: true });
    window.addEventListener("resize", request);
    return () => { cancelAnimationFrame(frame); window.removeEventListener("scroll", request); window.removeEventListener("resize", request); };
  }, []);

  const total = booked.slice(0, checked).reduce((sum, receipt) => sum + totalOf(receipt), 0);
  return <figure className="checked-list">
    <ul ref={list}>{booked.map((receipt, index) => <li key={receipt.shop} className={index < checked ? "is-checked" : ""}>
      <svg viewBox="0 0 32 32" aria-hidden="true"><rect x="3" y="6" width="22" height="22" rx="3" /><path pathLength="1" d="M8 16.5c2 1.6 3.6 3.6 5 6.2C16.5 15 21.5 8.5 29.5 3.5" /></svg>
      <span>{shopName(receipt.shop)}</span><span>€ {amount(totalOf(receipt))}</span>
    </li>)}</ul>
    <div className="checked-total"><span>Uitgaven</span><strong>€ {amount(total)}</strong></div>
    <figcaption>Voorbeeldgegevens</figcaption>
  </figure>;
}

export default function Home() {
  const story = useRef<HTMLElement>(null);
  function showStory() {
    const first = story.current?.querySelector<HTMLElement>("[data-story-step]");
    if (!first) return;
    first.focus({ preventScroll: true });
    first.scrollIntoView({
      block: "center",
      behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "instant" : "smooth",
    });
  }

  const { hash, search } = useLocation();
  if (hash === "#how-it-works" || hash === "#features") {
    return <Navigate to={{ pathname: "/mogelijkheden", search }} replace />;
  }

  return <>
    <section className="hero container">
      <div className="hero-copy">
        <h1>Je bonnen<br />en uitgaven<br />bij elkaar</h1>
        <p>Maak een foto van je bon. Numico leest hem uit, jij controleert de bedragen.</p>
        <button type="button" className="button button-large" onClick={showStory}>Bekijk hoe het werkt</button>
      </div>
    </section>

    <section ref={story} className="story container" aria-label="Zo werkt het">
      {steps.map(({ title, text }) => <div className="story-step" key={title} tabIndex={-1} data-story-step>
        <div className="story-copy"><h2>{title}</h2><p>{text}</p></div>
      </div>)}
    </section>

    <section className="checked container">
      <div className="checked-copy">
        <h2>Alleen wat jij afvinkt, telt mee</h2>
        <Link to="/mogelijkheden" className="text-link">Bekijk de mogelijkheden</Link>
      </div>
      <CheckedList />
    </section>

    <section className="closing">
      <div className="container">
        <h2>{SIGNUPS_OPEN ? "Probeer Numico gratis" : "Gratis tijdens de pilot"}</h2>
        <div className="closing-actions"><SignupLink className="button button-large button-paper" /><Link to="/prijzen" className="text-link">Bekijk de prijzen</Link></div>
      </div>
    </section>
  </>;
}
