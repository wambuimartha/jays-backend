<?php

namespace Database\Seeders;

use App\Models\AccessRequest;
use App\Models\Agreement;
use App\Models\Country;
use App\Models\HostApplication;
use App\Models\Invitation;
use App\Models\MessageTemplate;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Kenya active country
        Country::updateOrCreate(
            ['code' => 'KE'],
            ['name' => 'Kenya', 'phone_code' => '+254', 'is_active' => true]
        );

        // 2. Settings
        $settings = [
            'target_homes' => 10,
            'calendar_stale_days' => 14,
            'retention_months' => 24,
            'invitation_valid_days' => 7,
            'score_approve' => 24,
            'score_conditional' => 18,
            'score_defer' => 12,
            'guest_features_enabled' => false,
        ];

        foreach ($settings as $key => $val) {
            Setting::updateOrCreate(['key' => $key], ['value' => $val]);
        }

        // 3. Agreements
        Agreement::updateOrCreate(
            ['type' => 'host_partner', 'version' => 'v1.0'],
            [
                'title' => 'JAYS Host–Partner Agreement: Booking Calendar & Availability Clauses',
                'is_active' => true,
                'content' => "1. Definitions\n\"Availability Calendar\" means the digital schedule maintained by the Host Partner on the JAYS Platform indicating dates on which the Host Partner's home is available and ready to receive Guests.\n\n2. Mandatory Calendar Participation\n2.1 Calendar Maintenance Obligation: The Host Partner shall maintain an accurate and up-to-date Availability Calendar on the JAYS Platform.\n2.2 Hosting Readiness Representation: By publishing availability, the Host Partner represents and warrants that the home is genuinely available, suitable, and prepared to host Guests.\n\n3. Accuracy and Reliability of Availability\n3.1 Duty of Accuracy: Host Partner shall ensure all availability accurately reflects actual capacity.\n3.2 Prohibition of Speculative Availability: Speculative availability is prohibited.\n\n4. Booking Confirmation and Calendar Locking\nUpon confirmation, availability is locked.\n\n5. Cancellations and Penalties\nHost-initiated cancellations without reasonable cause constitute a material breach.\n\n[Full approved text from legal counsel]",
            ]
        );

        Agreement::updateOrCreate(
            ['type' => 'statutory_legal', 'version' => 'v1.0'],
            [
                'title' => 'JAYS Host Partner Obligations: Statutory and Legal Requirements',
                'is_active' => true,
                'content' => "1. Purpose: Ensure all Host Partners operate in full compliance with Kenyan laws, regulations, and statutory requirements.\n\n2. Host Partner Obligations:\n- Business Registration & Licensing: Maintain required trade/home-stay licenses.\n- Tax Compliance: Remit applicable taxes and maintain records for at least 5 years.\n- Health, Safety & Hygiene: Functional water, sanitation, fire extinguishers, exits.\n- Insurance: Maintain property and liability coverage.\n- Data Protection: Comply with the Kenya Data Protection Act 2019.\n\n3. JAYS Disclaimer: JAYS acts solely as a platform intermediary.\n\n[Full approved text from legal counsel]",
            ]
        );

        // 4. Message Templates
        $templates = [
            [
                'code' => 'access_request_received',
                'name' => 'Access Request Acknowledgement',
                'subject' => 'We received your request to join JAYS Homestays',
                'body' => 'Thank you for reaching out to JAYS Homestays. Our coordination team reviews every referral carefully and will be in touch.',
            ],
            [
                'code' => 'invitation_sent',
                'name' => 'Host Invitation Link',
                'subject' => 'You are invited to join JAYS Homestays',
                'body' => 'You have received a personal invitation to join the JAYS Homestays host community. Please use your single-use link to join.',
            ],
            [
                'code' => 'application_submitted',
                'name' => 'Application Submitted',
                'subject' => 'Your JAYS Host Application has been received',
                'body' => 'Thank you for submitting your host application. Our team is reviewing your details and reference checks.',
            ],
            [
                'code' => 'calendar_stale_reminder',
                'name' => 'Calendar Update Reminder',
                'subject' => 'Reminder: Please confirm your JAYS availability calendar',
                'body' => 'Your calendar has not been confirmed in over 14 days. Please review and confirm your upcoming dates.',
            ],
            [
                'code' => 'document_expiring_reminder',
                'name' => 'Compliance Document Expiring',
                'subject' => 'Action required: A compliance document is expiring soon',
                'body' => 'One of your uploaded compliance documents is approaching expiry. Please upload an updated certificate.',
            ],
        ];

        foreach ($templates as $tmpl) {
            MessageTemplate::updateOrCreate(['code' => $tmpl['code']], $tmpl);
        }

        // 5. Demo Data: Requests in each status
        AccessRequest::updateOrCreate(
            ['email' => 'sarah.mwangi@example.com'],
            [
                'name' => 'Sarah Mwangi',
                'phone' => '+254712345001',
                'city_neighbourhood' => 'Karen, Nairobi',
                'referee_name' => 'Pastor David Karanja',
                'referee_relationship' => 'Senior Pastor',
                'referee_contact' => '+254722000001',
                'referee_church' => 'Nairobi Chapel',
                'line_about_you' => 'Mother of three, active in church hospitality ministry for 10 years.',
                'consent_given' => true,
                'status' => 'new',
            ]
        );

        AccessRequest::updateOrCreate(
            ['email' => 'joseph.otieno@example.com'],
            [
                'name' => 'Joseph Otieno',
                'phone' => '+254712345002',
                'city_neighbourhood' => 'Runda, Nairobi',
                'referee_name' => 'Elder Grace Kimani',
                'referee_relationship' => 'Home Fellowship Leader',
                'referee_contact' => '+254722000002',
                'referee_church' => 'Mavuno Church',
                'line_about_you' => 'Agricultural consultant with a quiet guest wing.',
                'consent_given' => true,
                'status' => 'declined',
                'declined_reason' => 'Located outside our current pilot zone.',
            ]
        );

        // 6. Demo Data: 3 Active Hosts with properties and photos
        $hostsData = [
            [
                'name' => 'Grace Wanjiku',
                'email' => 'grace.wanjiku@example.com',
                'phone' => '+254712000010',
                'category' => 'home_stay',
                'property_type' => 'Private room',
                'guest_access' => 'Private room',
                'city' => 'Kilimani, Nairobi',
                'desc' => 'Serene guest suite in a secure family compound with garden access and breakfast.',
            ],
            [
                'name' => 'Samuel & Ruth Kiprop',
                'email' => 'samuel.kiprop@example.com',
                'phone' => '+254712000020',
                'category' => 'farm_stay',
                'property_type' => 'Farmhouse',
                'guest_access' => 'Entire place',
                'city' => 'Limuru, Kiambu',
                'desc' => 'Tea farm retreat with panoramic views of the Great Rift Valley, fresh milk and produce.',
            ],
            [
                'name' => 'Dr. Andrew Mutua',
                'email' => 'andrew.mutua@example.com',
                'phone' => '+254712000030',
                'category' => 'guest_house',
                'property_type' => 'Managed guesthouse',
                'guest_access' => 'Entire place',
                'city' => 'Karen, Nairobi',
                'desc' => 'Dedicated 3-bedroom guesthouse within our gated residential property.',
            ],
        ];

        foreach ($hostsData as $h) {
            $user = User::updateOrCreate(
                ['email' => $h['email']],
                [
                    'name' => $h['name'],
                    'phone' => $h['phone'],
                    'whatsapp_opt_in' => true,
                    'role' => 'host',
                    'status' => 'active',
                    'access_level' => 'active',
                    'last_login_at' => now()->subDays(rand(1, 10)),
                ]
            );

            $app = HostApplication::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'status' => 'approved',
                    'submitted_at' => now()->subDays(30),
                    'answers' => [
                        'a_basic' => [
                            'name' => $h['name'],
                            'category' => $h['category'],
                            'property_type' => $h['property_type'],
                            'city' => $h['city'],
                        ],
                    ],
                ]
            );

            $prop = Property::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'name' => "{$h['name']}'s Homestay",
                    'category' => $h['category'],
                    'property_type' => $h['property_type'],
                    'guest_access' => $h['guest_access'],
                    'city_neighbourhood' => $h['city'],
                    'description' => $h['desc'],
                    'bathrooms' => 'Private ensuite',
                    'amenities' => ['Wi-Fi', 'Breakfast included', 'Hot water', 'Secure parking'],
                    'safety_features' => ['First aid kit', 'Fire extinguisher', 'Smoke detector'],
                    'status' => 'active',
                    'last_calendar_confirmed_at' => now()->subDays(rand(1, 5)),
                ]
            );

            // Add demo property photos
            PropertyPhoto::firstOrCreate(
                ['property_id' => $prop->id, 'path' => '/images/02-home-card-shared-meal-family-dinner.jpg'],
                ['order' => 1, 'caption' => 'Dining area']
            );
            PropertyPhoto::firstOrCreate(
                ['property_id' => $prop->id, 'path' => '/images/04-home-card-evening-porch-chat-courtyard.jpg'],
                ['order' => 2, 'caption' => 'Veranda']
            );
        }
    }
}
