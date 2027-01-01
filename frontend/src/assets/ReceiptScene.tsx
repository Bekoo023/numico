import { useEffect, useRef } from "react";
import {
  AmbientLight, BufferAttribute, BufferGeometry, CanvasTexture, Color, DirectionalLight, DoubleSide, Group, Mesh,
  MeshBasicMaterial, MeshLambertMaterial, PCFShadowMap, PerspectiveCamera, PlaneGeometry, Scene, ShadowMaterial,
  SRGBColorSpace, Vector2, WebGLRenderer,
} from "three";
import { amount, sampleReceipts, totalOf, vatOf } from "./sampleReceipts";
import type { SampleReceipt } from "./sampleReceipts";

const PAPER_WIDTH = 2.3;
const TEXTURE_WIDTH = 440;
const CAMERA_Z = 20;
const PEN = 0x2438c9;

type Pose = { x: number; y: number; z: number; r: number; s: number };
type Drawn = { texture: CanvasTexture; height: number; shopY: number; totalY: number; vatY: number };

const clamp = (value: number, min = 0, max = 1) => Math.min(max, Math.max(min, value));
const ease = (t: number) => t * t * (3 - 2 * t);
const ramp = (value: number, from: number, to: number) => clamp((value - from) / (to - from));

// Loose on the desk: x and y are fractions of half the visible area, so the headline on the left stays clear.
const LOOSE_WIDE = [
  [.5, .02, 1.7, -.13], [.83, .55, .3, .36], [.25, .74, .2, -.42], [.87, -.4, .8, -.24], [.24, -.66, .6, .3], [.57, -.86, .1, .1],
  [.56, .93, 0, -.14], [1.03, .1, 0, .5], [-.14, -1.05, .2, -.32], [-.55, -1.12, .1, .42], [-.95, -1.0, .3, -.5], [.0, 1.15, .1, .24],
];
const LOOSE_NARROW = [
  [.2, -.5, 1.4, -.14], [.95, -.46, .3, .36], [-.68, -.42, .3, .3], [.86, -.78, .6, -.3], [-.4, -.86, .7, -.22], [.32, -1.02, .1, .14],
  [-1.05, -.72, 0, -.5], [1.1, -.52, 0, .5], [-.1, -1.2, .2, -.3], [-.9, -1.1, .1, .4], [.8, -1.16, .3, -.4], [1.15, -.88, .1, .3],
];
// Pages with forms and text only get receipts along the edges.
const EDGES = [
  [-.99, .7, .4, .3], [.99, .62, .4, -.28], [-1.0, -.42, .3, -.36], [1.01, -.36, .5, .32], [-.72, -1.04, .2, .2], [.68, -1.06, .2, -.22],
  [.74, 1.1, .1, .16], [-.62, 1.14, .1, -.2],
];

function drawReceipt(receipt: SampleReceipt, anisotropy: number): Drawn {
  const line = 34, margin = 30, zigzag = 11;
  const height = 372 + receipt.items.length * line;
  const canvas = document.createElement("canvas");
  canvas.width = TEXTURE_WIDTH; canvas.height = height;
  const ctx = canvas.getContext("2d")!;
  const right = TEXTURE_WIDTH - margin;
  const mono = "Consolas, Menlo, 'DejaVu Sans Mono', monospace";
  ctx.beginPath(); ctx.moveTo(0, zigzag);
  for (let x = 0; x < TEXTURE_WIDTH; x += zigzag * 2) { ctx.lineTo(x + zigzag, 0); ctx.lineTo(x + zigzag * 2, zigzag); }
  for (let x = TEXTURE_WIDTH; x > 0; x -= zigzag * 2) { ctx.lineTo(x, height - zigzag); ctx.lineTo(x - zigzag, height); }
  ctx.lineTo(0, height - zigzag); ctx.closePath();
  ctx.fillStyle = "#ffffff"; ctx.fill();

  ctx.fillStyle = "#23262b"; ctx.textBaseline = "middle";
  const text = (value: string, x: number, y: number, size: number, align: CanvasTextAlign = "left", weight = 400) => {
    ctx.font = `${weight} ${size}px ${mono}`; ctx.textAlign = align; ctx.fillText(value, x, y);
  };
  const dashes = (y: number) => { ctx.fillStyle = "#8b9099"; for (let x = margin; x < right; x += 13) ctx.fillRect(x, y, 7, 2); ctx.fillStyle = "#23262b"; };
  const shopY = 62;
  text(receipt.shop, TEXTURE_WIDTH / 2, shopY, 36, "center", 700);
  text(`${receipt.place}  ${receipt.date}`, TEXTURE_WIDTH / 2, 102, 21, "center");
  dashes(132);
  let y = 162;
  receipt.items.forEach(([name, cents]) => { text(name, margin, y, 23); text(amount(cents), right, y, 23, "right"); y += line; });
  dashes(y - 4);
  const totalY = y + 36, vatY = y + 82;
  text("TOTAAL", margin, totalY, 32, "left", 700); text(amount(totalOf(receipt)), right, totalY, 32, "right", 700);
  text(`BTW ${receipt.vatRate}%`, margin, vatY, 23); text(amount(vatOf(receipt)), right, vatY, 23, "right");
  // A barcode that differs per shop.
  let seed = receipt.shop.length * 31 + totalOf(receipt);
  for (let x = margin + 40; x < right - 40;) { seed = (seed * 73 + 41) % 997; const bar = 2 + seed % 5; ctx.fillRect(x, vatY + 34, bar, 46); x += bar + 2 + seed % 4; }

  const texture = new CanvasTexture(canvas);
  texture.colorSpace = SRGBColorSpace; texture.anisotropy = anisotropy;
  const scale = PAPER_WIDTH / TEXTURE_WIDTH;
  const world = (pixel: number) => (height / 2 - pixel) * scale;
  return { texture, height: height * scale, shopY: world(shopY), totalY: world(totalY), vatY: world(vatY) };
}

/** A flat ribbon along a path; the draw range lets the pen write it gradually. */
function ribbon(points: Vector2[], width: number, bend: (x: number, y: number) => number) {
  const positions = new Float32Array(points.length * 6);
  const index: number[] = [];
  points.forEach((point, i) => {
    const direction = points[Math.min(i + 1, points.length - 1)].clone().sub(points[Math.max(i - 1, 0)]).normalize();
    const pressure = width * (.72 + .28 * Math.sin(i * .33)) / 2;
    [1, -1].forEach((side, k) => {
      const x = point.x - direction.y * pressure * side, y = point.y + direction.x * pressure * side;
      positions.set([x, y, bend(x, y) + .035], (i * 2 + k) * 3);
    });
    if (i) { const a = (i - 1) * 2; index.push(a, a + 1, a + 2, a + 1, a + 3, a + 2); }
  });
  const geometry = new BufferGeometry();
  geometry.setAttribute("position", new BufferAttribute(positions, 3));
  geometry.setIndex(index); geometry.setDrawRange(0, 0);
  return geometry;
}
const write = (geometry: BufferGeometry, progress: number) => geometry.setDrawRange(0, Math.floor(progress * (geometry.index!.count / 6)) * 6);
const loop = (x: number, y: number, rx: number, ry: number) => Array.from({ length: 90 }, (_, i) => {
  const turn = i / 89, angle = 2.5 - turn * Math.PI * 2.16, drift = 1 + turn * .07;
  return new Vector2(x + Math.cos(angle) * rx * drift, y + Math.sin(angle) * ry * drift + Math.cos(angle) * .03);
});
const tick = (x: number, y: number, size: number) => Array.from({ length: 30 }, (_, i) => {
  const t = i / 29;
  return t < .32 ? new Vector2(x + t / .32 * size * .36, y - t / .32 * size * .42)
    : new Vector2(x + size * .36 + (t - .32) / .68 * size * .86, y - size * .42 + ((t - .32) / .68) ** .9 * size * 1.16);
});

/**
 * Receipts on a desk. With `story` they follow the [data-story-step] blocks on the page:
 * loose, photographed, checked with a pen and finally sorted.
 */
export default function ReceiptScene({ story }: { story: boolean }) {
  const mountRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const mount = mountRef.current;
    if (!mount || (!story && window.matchMedia("(max-width: 900px)").matches)) return;
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
    const compact = window.matchMedia("(max-width: 800px)").matches;
    let renderer: WebGLRenderer;
    try { renderer = new WebGLRenderer({ alpha: true, antialias: true, powerPreference: "low-power" }); }
    catch { return; } // Without WebGL the plain desk colour remains.
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, compact ? 1.5 : 1.75));
    renderer.shadowMap.enabled = true; renderer.shadowMap.type = PCFShadowMap;
    mount.appendChild(renderer.domElement);

    const scene = new Scene();
    const desk = new Group();
    scene.add(desk);
    const camera = new PerspectiveCamera(35, 1, 1, 60);
    scene.add(new AmbientLight(0xffffff, 2.05));
    const lamp = new DirectionalLight(0xffffff, 1.35);
    lamp.position.set(-4, 7, 19); lamp.castShadow = true;
    lamp.shadow.mapSize.set(1024, 1024);
    lamp.shadow.radius = 5; lamp.shadow.bias = -.002;
    Object.assign(lamp.shadow.camera, compact ? { left: -6, right: 6, top: 9, bottom: -9, near: 1, far: 45 } : { left: -17, right: 17, top: 12, bottom: -12, near: 1, far: 45 });
    scene.add(lamp);

    const disposables: { dispose: () => void }[] = [];
    const keep = <T extends { dispose: () => void }>(item: T) => { disposables.push(item); return item; };
    const shadowPlane = new Mesh(keep(new PlaneGeometry(90, 60)), keep(new ShadowMaterial({ opacity: .2, color: 0x1c2540 })));
    shadowPlane.position.z = -.9; shadowPlane.receiveShadow = true;
    desk.add(shadowPlane);

    const ink = keep(new MeshBasicMaterial({ color: PEN, side: DoubleSide }));
    const samples = story ? sampleReceipts : sampleReceipts.slice(0, EDGES.length);
    const anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
    const papers = samples.map((receipt, index) => {
      const drawn = drawReceipt(receipt, anisotropy);
      keep(drawn.texture);
      const curl = index === 0 ? .1 : .2 + (index * 37 % 10) * .028;
      const bend = (x: number, y: number) => curl * (y / drawn.height * 2) ** 2 + x * y * (index % 2 ? .05 : -.05) * curl;
      const geometry = keep(new PlaneGeometry(PAPER_WIDTH, drawn.height, 6, 20));
      const position = geometry.attributes.position;
      for (let i = 0; i < position.count; i++) position.setZ(i, bend(position.getX(i), position.getY(i)));
      geometry.computeVertexNormals();
      const mesh = new Mesh(geometry, keep(new MeshLambertMaterial({ map: drawn.texture, alphaTest: .5, side: DoubleSide })));
      mesh.castShadow = true; mesh.receiveShadow = true;
      desk.add(mesh);
      const check = keep(ribbon(tick(PAPER_WIDTH * .1, -drawn.height * .37, .62), .085, bend));
      const marks = index ? [] : [
        ribbon(loop(0, drawn.shopY + .02, .93, .165), .034, bend), ribbon(loop(.75, drawn.totalY, .34, .125), .034, bend), ribbon(loop(.85, drawn.vatY, .245, .1), .034, bend),
      ].map(keep);
      if (story) [check, ...marks].forEach(item => mesh.add(new Mesh(item, ink)));
      return { mesh, height: drawn.height, check, marks };
    });

    // The corners of a camera viewfinder around the receipt that is being photographed.
    const cornerInk = keep(new MeshBasicMaterial({ color: new Color(0x14171c), transparent: true, side: DoubleSide }));
    const viewfinder = new Group();
    const frameW = PAPER_WIDTH / 2 + .2, frameH = papers[0].height / 2 + .18;
    [[-1, 1], [1, 1], [1, -1], [-1, -1]].forEach(([sx, sy]) => {
      const arm = .34, points = [new Vector2(sx * (frameW - arm), sy * frameH), new Vector2(sx * frameW, sy * frameH), new Vector2(sx * frameW, sy * (frameH - arm))];
      points.slice(1).forEach((point, i) => {
        const from = points[i], horizontal = from.y === point.y;
        const bar = new Mesh(keep(new PlaneGeometry(horizontal ? arm + .024 : .024, horizontal ? .024 : arm + .024)), cornerInk);
        bar.position.set((from.x + point.x) / 2, (from.y + point.y) / 2, 0);
        viewfinder.add(bar);
      });
    });
    viewfinder.visible = false;
    desk.add(viewfinder);

    let halfW = 1, halfH = 1, narrow = false, poses: Pose[][] = [], anchors: number[] = [];
    function arrange() {
      const base = narrow ? .8 : 1;
      const loose: Pose[] = (story ? narrow ? LOOSE_NARROW : LOOSE_WIDE : EDGES).map(([x, y, z, r]) => ({ x: x * halfW, y: y * halfH, z, r, s: base }));
      if (!story) { poses = [loose]; return; }
      const cx = narrow ? 0 : halfW * .5, cy = narrow ? halfH * .34 : -halfH * .07;
      const lift = narrow ? 1.8 : 4, perspective = CAMERA_Z / (CAMERA_Z - lift);
      const s = Math.min((narrow ? .92 : 1.2) * halfH / papers[0].height / perspective, halfW * (narrow ? 1.25 : .8) / PAPER_WIDTH / perspective);
      const focus = (r: number, grow: number): Pose[] => loose.map((pose, i) => i
        ? { ...pose, x: cx + (pose.x - cx) * 2.1, y: cy + (pose.y - cy) * 2.3 + (narrow ? -halfH * .4 : 0) }
        : { x: cx / perspective, y: cy / perspective, z: lift, r, s: s * grow });
      const columns = 4, rows = 3, tallest = Math.max(...papers.map(paper => paper.height));
      const areaW = narrow ? halfW * 1.84 : halfW * .92, areaH = halfH * (narrow ? 1.12 : 1.62);
      const cellW = areaW / columns, cellH = areaH / rows;
      const small = Math.min(cellW * .86 / PAPER_WIDTH, cellH * .92 / tallest);
      const gapX = Math.min(cellW, small * PAPER_WIDTH * 1.2);
      const sorted = papers.map((paper, i): Pose => ({
        x: cx + (i % columns - (columns - 1) / 2) * gapX,
        y: cy + ((rows - 1) / 2 - Math.floor(i / columns)) * cellH + (tallest - paper.height) * small / 2,
        z: 0, r: 0, s: small,
      }));
      poses = [loose, focus(-.05, .94), focus(.03, 1), sorted];
    }
    function measure() {
      const height = window.innerHeight;
      anchors = [0, ...Array.from(document.querySelectorAll<HTMLElement>("[data-story-step]"), element => {
        const box = element.getBoundingClientRect();
        return Math.max(1, box.top + window.scrollY + box.height / 2 - height / 2);
      })];
    }
    function progress() {
      if (!story || anchors.length < 2) return 0;
      const y = window.scrollY, next = anchors.findIndex(anchor => anchor > y);
      if (next < 0) return anchors.length - 1;
      return next === 0 ? 0 : next - 1 + (y - anchors[next - 1]) / (anchors[next] - anchors[next - 1]);
    }

    const pointer = new Vector2(), gust = new Vector2(99, 99);
    let current = 0, frame = 0, last = 0, clock = 0, disposed = false, lost = false;
    let falling = false;

    function place(time: number, p: number) {
      const last = poses.length - 1;
      papers.forEach(({ mesh, check }, i) => {
        const stage = clamp(p, 0, last), from = Math.min(Math.floor(stage), Math.max(0, last - 1)), to = Math.min(from + 1, last);
        const delay = from === 2 ? i * .022 : 0;
        const t = ease(ramp(stage - from, .16 + delay, .62 + delay));
        const a = poses[from][i], b = poses[to][i];
        const mix = (k: keyof Pose) => a[k] + (b[k] - a[k]) * t;
        let x = mix("x"), y = mix("y"), z = mix("z") + Math.sin(t * Math.PI) * (from === 2 ? 1.2 : .4), r = mix("r");
        const calm = story ? 1 - ramp(p, 2.2, 2.8) : 1;
        z += Math.sin(time * .7 + i * 1.9) * .12 * calm;
        r += Math.sin(time * .45 + i * 2.3) * .018 * calm;
        let tiltX = Math.sin(time * .5 + i) * .03 * calm, tiltY = Math.cos(time * .42 + i * 1.3) * .035 * calm;
        // Moving the mouse lifts nearby paper, like a draught across the desk.
        const dx = x - gust.x, dy = y - gust.y, near = Math.exp(-(dx * dx + dy * dy) / 7) * calm;
        z += near * .7; tiltX += -dy * near * .13; tiltY += dx * near * .13;
        if (falling) {
          const drop = 1 - (1 - ramp(time, .05 + i * .07, 1.25 + i * .07)) ** 3;
          y += (1 - drop) * halfH * 2.7; x += (1 - drop) * Math.sin(i * 2.1) * 1.6; z += (1 - drop) * 2.4;
          r += (1 - drop) * (i % 2 ? 1.5 : -1.3); tiltX += (1 - drop) * .8;
        }
        mesh.position.set(x, y, z); mesh.rotation.set(tiltX, tiltY, r); mesh.scale.setScalar(mix("s"));
        if (story) write(check, ramp(p, 2.72 + i * .012, 2.86 + i * .012));
      });
      if (falling && time > 2.3) falling = false;
      if (!story) return;
      papers[0].marks.forEach((mark, i) => write(mark, ease(ramp(p, 1.42 + i * .17, 1.6 + i * .17))));
      const shown = ramp(p, .6, .85) * (1 - ramp(p, 1.12, 1.35));
      viewfinder.visible = shown > 0; cornerInk.opacity = shown;
      viewfinder.position.copy(papers[0].mesh.position); viewfinder.position.z += .3;
      viewfinder.scale.setScalar(papers[0].mesh.scale.x * (1.14 - .14 * ease(ramp(p, .6, .95))));
      // After the last step the sorted receipts scroll away together with the page.
      desk.position.y = Math.max(0, window.scrollY - anchors[anchors.length - 1]) / window.innerHeight * halfH * 2;
    }
    const outOfView = () => story ? window.scrollY > anchors[anchors.length - 1] + window.innerHeight * 1.1 : window.scrollY > window.innerHeight * 1.1;
    function render(now: number) {
      frame = 0;
      if (disposed || lost || document.hidden) return;
      const delta = last ? Math.min((now - last) / 1000, .05) : 0;
      last = now;
      const target = progress();
      if (reducedMotion.matches) {
        falling = false;
        const hidden = outOfView();
        renderer.domElement.style.visibility = hidden ? "hidden" : "";
        if (!hidden) { place(0, Math.round(target)); renderer.render(scene, camera); }
        return; // Rendered again on scroll and resize only.
      }
      clock += delta;
      current += (target - current) * (1 - Math.exp(-delta * 7));
      const hidden = outOfView();
      renderer.domElement.style.visibility = hidden ? "hidden" : "";
      if (!hidden) {
        const follow = 1 - Math.exp(-delta * 4);
        gust.lerp(new Vector2(pointer.x * halfW, pointer.y * halfH), follow);
        camera.position.x += (pointer.x * .45 - camera.position.x) * follow;
        camera.position.y += (pointer.y * .3 - camera.position.y) * follow;
        camera.lookAt(0, 0, 0);
        place(clock, current);
        renderer.render(scene, camera);
      }
      frame = requestAnimationFrame(render);
    }
    const restart = () => { cancelAnimationFrame(frame); last = 0; frame = requestAnimationFrame(render); };
    const onScroll = () => { if (reducedMotion.matches && !frame) frame = requestAnimationFrame(render); };
    const onPointer = (event: PointerEvent) => {
      if (event.pointerType === "mouse") pointer.set(event.clientX / window.innerWidth * 2 - 1, 1 - event.clientY / window.innerHeight * 2);
    };
    const resize = () => {
      const width = mount.clientWidth, height = Math.max(mount.clientHeight, 1);
      camera.aspect = width / height; camera.position.z = CAMERA_Z; camera.updateProjectionMatrix();
      renderer.setSize(width, height);
      halfH = Math.tan(camera.fov * Math.PI / 360) * CAMERA_Z; halfW = halfH * camera.aspect;
      narrow = width <= 800;
      arrange(); measure(); restart();
    };
    const onLost = (event: Event) => { event.preventDefault(); lost = true; };
    const onRestored = () => { lost = false; restart(); };

    resize();
    current = progress();
    falling = !reducedMotion.matches && current < .3;
    const observer = new ResizeObserver(resize);
    observer.observe(mount);
    const contentObserver = new ResizeObserver(measure);
    contentObserver.observe(document.body);
    window.addEventListener("scroll", onScroll, { passive: true });
    window.addEventListener("pointermove", onPointer, { passive: true });
    document.addEventListener("visibilitychange", restart);
    reducedMotion.addEventListener("change", restart);
    renderer.domElement.addEventListener("webglcontextlost", onLost);
    renderer.domElement.addEventListener("webglcontextrestored", onRestored);
    return () => {
      disposed = true;
      cancelAnimationFrame(frame);
      observer.disconnect(); contentObserver.disconnect();
      window.removeEventListener("scroll", onScroll);
      window.removeEventListener("pointermove", onPointer);
      document.removeEventListener("visibilitychange", restart);
      reducedMotion.removeEventListener("change", restart);
      renderer.domElement.removeEventListener("webglcontextlost", onLost);
      renderer.domElement.removeEventListener("webglcontextrestored", onRestored);
      disposables.forEach(item => item.dispose());
      lamp.dispose(); renderer.dispose(); renderer.domElement.remove();
    };
  }, [story]);
  return <div ref={mountRef} className="receipt-scene" />;
}
