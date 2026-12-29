import { Head, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Props = {
    preview: boolean;
    revealed: boolean;
    closedReason: string | null;
    token: string | null;
    greeting: {
        occasion: string;
        year: number;
        headline: string;
        recipient: string | null;
        company: string | null;
        personal_message: string | null;
        signature: string | null;
        hide_message_after_open: boolean;
    };
    yearStory: {
        lines: string[];
    } | null;
    brand: {
        name: string | null;
        tagline: string | null;
        logo_url: string | null;
        primary_color: string;
        website: string | null;
    };
};

export default function PublicGreeting({ preview, revealed, closedReason, token, greeting, yearStory, brand }: Props) {
    const [opening, setOpening] = useState(false);
    const [burst, setBurst] = useState(0);
    const accent = brand.primary_color || '#d4af67';
    const stars = useMemo(
        () =>
            Array.from({ length: 28 }, (_, index) => ({
                id: index,
                left: `${(index * 37) % 100}%`,
                top: `${(index * 53) % 100}%`,
                delay: `${(index % 7) * 0.35}s`,
                size: index % 4 === 0 ? 3 : 2,
            })),
        [],
    );

    function startFireworks() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        setBurst((value) => value + 1);
    }

    useEffect(() => {
        if (closedReason) {
            return;
        }

        startFireworks();
    }, [closedReason, revealed]);

    function openGreeting() {
        if (preview || !token || opening) {
            return;
        }

        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        setOpening(true);
        startFireworks();

        window.setTimeout(() => {
            router.post(`/g/${token}/open`);
        }, reduceMotion ? 0 : 2200);
    }

    return (
        <div className="relative min-h-screen overflow-hidden bg-[#070b16] text-white">
            <Head title={greeting.headline}>
                <meta name="robots" content="noindex,nofollow" />
                <link
                    href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&display=swap"
                    rel="stylesheet"
                />
            </Head>

            <div className="pointer-events-none absolute inset-0">
                {stars.map((star) => (
                    <span
                        key={star.id}
                        className="absolute rounded-full bg-white/80"
                        style={{
                            left: star.left,
                            top: star.top,
                            width: star.size,
                            height: star.size,
                            animation: `greeting-twinkle 3.2s ease-in-out ${star.delay} infinite`,
                        }}
                    />
                ))}
                <div
                    className="absolute -top-24 left-1/2 h-72 w-72 -translate-x-1/2 rounded-full blur-3xl"
                    style={{ background: `${accent}55` }}
                />
            </div>

            <Fireworks key={burst} active={burst > 0} accent={accent} />

            <style>{`
                @keyframes greeting-twinkle { 0%, 100% { opacity: .25; } 50% { opacity: 1; } }
                @keyframes greeting-rise { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: translateY(0); } }
            `}</style>

            <main className="relative z-10 mx-auto flex min-h-screen w-full max-w-lg flex-col px-6 py-10">
                {closedReason ? (
                    <section className="flex flex-1 flex-col items-center justify-center text-center">
                        <BrandLogo logoUrl={brand.logo_url} />
                        <p className="mt-8 text-xs tracking-[0.35em] text-white/50 uppercase">A note for {greeting.recipient}</p>
                        <h1 className="mt-4 font-['Cormorant_Garamond'] text-4xl">This greeting has closed</h1>
                        <p className="mt-3 max-w-sm text-sm text-white/60">
                            {closedReason === 'expired'
                                ? 'The New Year note is no longer open.'
                                : 'This link is no longer available.'}
                        </p>
                    </section>
                ) : !revealed ? (
                    <section className="flex flex-1 flex-col items-center justify-center text-center">
                        <BrandLogo logoUrl={brand.logo_url} />
                        <h1 className="mt-8 font-['Cormorant_Garamond'] text-6xl leading-[0.95] tracking-tight text-[#f4e2b3] sm:text-7xl">
                            Happy New Year
                        </h1>
                        <p className="mt-6 font-['Cormorant_Garamond'] text-3xl text-white/90">{greeting.recipient}</p>
                        <p className="mt-4 max-w-xs text-sm text-white/65">Tap to open. This was written for you.</p>
                        <button
                            type="button"
                            onClick={openGreeting}
                            disabled={opening}
                            className="mt-10 rounded-full px-8 py-3 text-sm font-medium text-[#070b16] shadow-lg"
                            style={{ background: `linear-gradient(135deg, #f4e2b3, ${accent})` }}
                        >
                            {opening ? 'Opening…' : 'Open'}
                        </button>
                    </section>
                ) : (
                    <section className="flex flex-1 flex-col items-center justify-center py-10" style={{ animation: 'greeting-rise .7s ease' }}>
                        <BrandLogo logoUrl={brand.logo_url} />
                        <h1 className="mt-8 text-center font-['Cormorant_Garamond'] text-6xl leading-[0.95] tracking-tight text-[#f4e2b3] sm:text-7xl">
                            Happy New Year
                        </h1>
                        <p className="mt-5 text-center font-['Cormorant_Garamond'] text-3xl text-white">{greeting.recipient}</p>
                        {greeting.headline && greeting.headline !== 'Happy New Year' && (
                            <p className="mt-3 text-center text-base text-white/70">{greeting.headline}</p>
                        )}

                        {greeting.personal_message && (
                            <p className="mt-8 text-center text-base leading-7 text-white/90">{greeting.personal_message}</p>
                        )}

                        {yearStory && (
                            <div className="mt-8">
                                <h2 className="text-center text-xs tracking-[0.3em] text-white/50 uppercase">Our year together</h2>
                                <ul className="mt-4 space-y-2 text-center text-sm leading-6 text-white/75">
                                    {yearStory.lines.map((line) => (
                                        <li key={line}>{line}</li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        <footer className="mt-10 text-center">
                            {greeting.signature && <div className="font-['Cormorant_Garamond'] text-2xl">{greeting.signature}</div>}
                            {brand.website && (
                                <a href={brand.website} className="mt-3 inline-block text-xs tracking-wide text-white/50 hover:text-white">
                                    {brand.website.replace(/^https?:\/\//, '')}
                                </a>
                            )}
                        </footer>
                    </section>
                )}
            </main>
        </div>
    );
}

function BrandLogo({ logoUrl }: { logoUrl: string | null }) {
    return (
        <div className="rounded-2xl bg-white p-3 shadow-lg">
            <img src={logoUrl || '/brand/logo-block.png'} alt="ARK CEYLON" className="h-20 w-auto object-contain" />
        </div>
    );
}

type Particle = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    life: number;
    color: string;
    size: number;
};

type Rocket = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    targetY: number;
    color: string;
};

function Fireworks({ active, accent }: { active: boolean; accent: string }) {
    const canvasRef = useRef<HTMLCanvasElement>(null);

    useEffect(() => {
        if (!active) {
            return;
        }

        const surface = canvasRef.current;
        if (!surface) {
            return;
        }

        const ctx = surface.getContext('2d');
        if (!ctx) {
            return;
        }

        const canvas = surface;
        const context = ctx;

        const colors = ['#f4e2b3', '#ffffff', '#ffd36a', '#ff8fab', accent, '#9ad7ff'];
        const particles: Particle[] = [];
        const rockets: Rocket[] = [];
        let burstTimer = 0;
        let running = true;

        let viewWidth = 0;
        let viewHeight = 0;

        function resize() {
            const dpr = window.devicePixelRatio || 1;
            viewWidth = canvas.clientWidth || window.innerWidth;
            viewHeight = canvas.clientHeight || window.innerHeight;
            canvas.width = Math.floor(viewWidth * dpr);
            canvas.height = Math.floor(viewHeight * dpr);
            context.setTransform(dpr, 0, 0, dpr, 0, 0);
        }

        function explode(x: number, y: number, color: string) {
            const count = 78 + Math.floor(Math.random() * 28);
            for (let i = 0; i < count; i += 1) {
                const angle = (Math.PI * 2 * i) / count + Math.random() * 0.25;
                const speed = 2.6 + Math.random() * 5.4;
                particles.push({
                    x,
                    y,
                    vx: Math.cos(angle) * speed,
                    vy: Math.sin(angle) * speed,
                    life: 1,
                    color: Math.random() > 0.3 ? color : colors[Math.floor(Math.random() * colors.length)],
                    size: 2.8 + Math.random() * 3.2,
                });
            }
        }

        function launch() {
            const color = colors[Math.floor(Math.random() * colors.length)];
            const fromLeft = Math.random() > 0.5;
            rockets.push({
                x: fromLeft ? viewWidth * (0.08 + Math.random() * 0.28) : viewWidth * (0.64 + Math.random() * 0.28),
                y: viewHeight + 8,
                vx: (Math.random() - 0.5) * 1.6,
                vy: -(8.5 + Math.random() * 4),
                targetY: viewHeight * (0.12 + Math.random() * 0.38),
                color,
            });
        }

        function tick() {
            if (!running) {
                return;
            }

            context.clearRect(0, 0, viewWidth, viewHeight);
            burstTimer += 1;

            const cadence = burstTimer < 180 ? 10 : 36;
            if (burstTimer % cadence === 0) {
                launch();
            }

            for (let i = rockets.length - 1; i >= 0; i -= 1) {
                const rocket = rockets[i];
                rocket.x += rocket.vx;
                rocket.y += rocket.vy;
                rocket.vy += 0.04;
                context.beginPath();
                context.fillStyle = rocket.color;
                context.shadowColor = rocket.color;
                context.shadowBlur = 16;
                context.arc(rocket.x, rocket.y, 3.4, 0, Math.PI * 2);
                context.fill();
                context.shadowBlur = 0;

                if (rocket.y <= rocket.targetY || rocket.vy >= 0) {
                    explode(rocket.x, rocket.y, rocket.color);
                    rockets.splice(i, 1);
                }
            }

            for (let i = particles.length - 1; i >= 0; i -= 1) {
                const particle = particles[i];
                particle.x += particle.vx;
                particle.y += particle.vy;
                particle.vy += 0.035;
                particle.vx *= 0.99;
                particle.life -= 0.016;
                context.globalAlpha = Math.max(particle.life, 0);
                context.beginPath();
                context.fillStyle = particle.color;
                context.shadowColor = particle.color;
                context.shadowBlur = 14;
                context.arc(particle.x, particle.y, particle.size, 0, Math.PI * 2);
                context.fill();
                context.shadowBlur = 0;
                context.globalAlpha = 1;

                if (particle.life <= 0) {
                    particles.splice(i, 1);
                }
            }

            window.requestAnimationFrame(tick);
        }

        resize();
        window.addEventListener('resize', resize);
        launch();
        launch();
        launch();
        explode(viewWidth * 0.18, viewHeight * 0.22, '#f4e2b3');
        explode(viewWidth * 0.82, viewHeight * 0.2, '#ff8fab');
        explode(viewWidth * 0.5, viewHeight * 0.16, accent);
        window.requestAnimationFrame(tick);

        return () => {
            running = false;
            window.removeEventListener('resize', resize);
        };
    }, [active, accent]);

    if (!active) {
        return null;
    }

    return <canvas ref={canvasRef} className="pointer-events-none absolute inset-0 z-20 h-full w-full" />;
}
