import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Call Force AI — Admin",
  description: "Super-admin panel for the Call Force AI calling platform.",
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
