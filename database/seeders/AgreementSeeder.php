<?php

namespace Database\Seeders;

use App\Models\Agreement;
use Illuminate\Database\Seeder;

class AgreementSeeder extends Seeder
{
    private const VERSION = 'v1.0';

    public function run(): void
    {
        Agreement::updateOrCreate(
            ['type' => 'host_partner', 'version' => self::VERSION],
            [
                'title' => 'JAYS Host–Partner Agreement: Booking Calendar & Availability Clauses',
                'is_active' => true,
                'content' => "1. Definitions\n\"Availability Calendar\" means the digital schedule maintained by the Host Partner on the JAYS Platform indicating dates on which the Host Partner's home is available and ready to receive Guests.\n\n2. Mandatory Calendar Participation\n2.1 Calendar Maintenance Obligation: The Host Partner shall maintain an accurate and up-to-date Availability Calendar on the JAYS Platform.\n2.2 Hosting Readiness Representation: By publishing availability, the Host Partner represents and warrants that the home is genuinely available, suitable, and prepared to host Guests.\n\n3. Accuracy and Reliability of Availability\n3.1 Duty of Accuracy: Host Partner shall ensure all availability accurately reflects actual capacity.\n3.2 Prohibition of Speculative Availability: Speculative availability is prohibited.\n\n4. Booking Confirmation and Calendar Locking\nUpon confirmation, availability is locked.\n\n5. Cancellations and Penalties\nHost-initiated cancellations without reasonable cause constitute a material breach.\n\n6. Communication & Coordination\nHost Partners agree to respond promptly to JAYS coordination updates via email, the Host Portal, and WhatsApp regarding bookings, calendar confirmations, and guest arrivals.\n\n7. Review & Standards\nJAYS reserves the right to temporarily lock or suspend calendars that remain unconfirmed past the platform confirmation interval.",
            ]
        );

        Agreement::updateOrCreate(
            ['type' => 'statutory_legal', 'version' => self::VERSION],
            [
                'title' => 'JAYS Host Partner Obligations: Statutory and Legal Requirements',
                'is_active' => true,
                'content' => "JAYS HOST PARTNER OBLIGATIONS – STATUTORY AND LEGAL REQUIREMENTS\n\n1. Purpose\nTo ensure that all Host Partners operate their homestay in full compliance with Kenyan laws, regulations, and statutory requirements, while clarifying JAYS' role and disclaimer of liability.\n\n2. Host Partner Obligations\nAs a JAYS Host Partner, you agree to:\n- Business Registration & Licensing: Maintain all required business, trade, or home-stay licenses as mandated by Kenyan law and comply with local municipal and zoning regulations.\n- Tax Compliance: Remit all applicable taxes (including income tax on hosting earnings, VAT where applicable, and local service charges) and maintain accurate records for at least 5 years per Kenya Revenue Authority (KRA) regulations.\n- Health, Safety, and Hygiene: Ensure functional water supply and sanitation, fire safety (extinguishers, emergency exits), electrical and structural safety, and clean, habitable guest rooms.\n- Insurance: Maintain any property, liability, or guest coverage insurance required under Kenyan law or recommended for homestays.\n- Data & Guest Privacy: Comply with the Kenya Data Protection Act 2019 when handling guest personal data and keep guest information secure.\n- Legal Disputes & Record-Keeping: Take full responsibility for legal claims, fines, or liabilities arising from property operations, and provide compliance documentation for audits if requested.\n\n3. Host Representations and Warranties\nBy participating on the JAYS platform, the Host Partner represents and warrants that they are legally eligible to operate a homestay in their jurisdiction, will comply with all applicable laws and regulations, do not infringe third-party rights, and will not engage in illegal or unsafe practices.\n\n4. JAYS Disclaimer\nJAYS acts solely as a platform intermediary and does not assume responsibility for host compliance with local, municipal, or national laws, host taxes or fines, guest injury or property damage on host premises, or claims arising from host non-compliance.\n\n5. Enforcement & Platform Rights\nJAYS reserves the right to request evidence of compliance (licenses, tax receipts, safety certificates), temporarily suspend or delist hosts for non-compliance, and permanently remove or report serious or repeated violations.\n\n6. Host Acknowledgment\nI, the Host Partner, confirm that I am fully responsible for complying with all Kenyan statutory, tax, licensing, and safety requirements relating to my homestay, acknowledge that JAYS provides platform services only, and agree to indemnify JAYS against claims arising from my failure to comply.",
            ]
        );
    }
}
