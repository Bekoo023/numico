import { Link } from "react-router-dom";
import { SIGNUPS_CLOSED_TEXT, SIGNUPS_OPEN } from "./administration/api";

/** The way to a new account, or a short notice while signing up is switched off. */
export default function SignupLink({ className }: { className: string }) {
  return SIGNUPS_OPEN
    ? <Link to="/register" className={className}>Account aanmaken</Link>
    : <p className="signup-closed">{SIGNUPS_CLOSED_TEXT}</p>;
}
