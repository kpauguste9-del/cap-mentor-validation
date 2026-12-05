/** Barre quadricolore Cap Mission : orange, bleu, vert, violet. */
export default function CapStripe({ className = '' }: { className?: string }) {
    return (
        <div className={'cap-stripe ' + className} aria-hidden="true">
            <i />
            <i />
            <i />
            <i />
        </div>
    );
}
