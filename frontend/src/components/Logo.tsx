import logo from "../assets/hasraaz_logo.png";
import darkLogo from "../assets/hasraaz_logo_dark.png";

/** The logo. Its text is white in the dark theme. */
export default function Logo({ className }: { className: string }) {
    return (
        <>
            <img
                src={logo}
                alt="Hasraaz AI Flow"
                className={`dark:hidden ${className}`}
            />
            <img
                src={darkLogo}
                alt="Hasraaz AI Flow"
                className={`not-dark:hidden ${className}`}
            />
        </>
    );
}
