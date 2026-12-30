<?php
/* Ready setups for each kind of business: its own words, stages, fields and usual steps. Everything can be changed later in Settings.
 *
 * words : lead, contact, company, deal => "one|many" (only what differs)
 * solo  : 1 = customers are people, so companies are hidden until the owner switches them on
 * stages: "name:chance:days before the warning", then the words for won and lost
 * leads, deals, contacts: own fields "Label|type|choice, choice"
 * steps : usual next steps, offered while planning an activity
 * offer : what is sold (used for made-up demo data only), price: a usual amount for each of them
 */
declare(strict_types=1);

function industries(): array
{
    static $m = null;
    return $m ??= [
        'realestate' => ['name' => L('Real estate'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Buyer|Buyers', 'company' => 'Broker or builder|Brokers and builders', 'deal' => 'Booking|Bookings'],
            'stages' => ['Requirement noted:10:5', 'Site visit planned:25:7', 'Site visited:45:7', 'Price discussion:65:10', 'Token paid:85:15'], 'won' => 'Booked', 'lost' => 'Not booked',
            'leads' => ['Property type|select|Flat, Villa, Plot, Shop, Office', 'Size|select|1 BHK, 2 BHK, 3 BHK, 4 BHK and more', 'Preferred area|text', 'Buying for|select|Own use, Investment, Rent', 'Wants to move by|date', 'Home loan needed|bool'],
            'deals' => ['Project|text', 'Unit number|text', 'Carpet area (sq ft)|int', 'Payment plan|select|Construction linked, Down payment, Flexible', 'Loan status|select|Not needed, Applied, Sanctioned', 'Agreement date|date'],
            'steps' => ['Plan a site visit', 'Send the price sheet', 'Share the floor plan', 'Collect the documents', 'Follow up after the visit'],
            'offer' => ['2 BHK in Palm Grove', '3 BHK in Palm Grove', 'Villa in Lakeside Enclave', 'Shop in Central Arcade', 'Plot in Green Acres'], 'price' => [7200000, 9800000, 18500000, 5400000, 3600000]],
        'education' => ['name' => L('Education and coaching'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Student|Students', 'company' => 'School or partner|Schools and partners', 'deal' => 'Admission|Admissions'],
            'stages' => ['Counselling:15:5', 'Campus visit or demo class:35:7', 'Application filled:55:7', 'Documents checked:75:7', 'Fee pending:90:7'], 'won' => 'Admitted', 'lost' => 'Did not join',
            'leads' => ['Course|text', 'Batch or session|text', 'Last class passed|text', 'Marks %|int', 'Parent name|text', 'Parent phone|phone', 'Mode|select|Classroom, Online, Hybrid'],
            'deals' => ['Course|text', 'Batch start|date', 'Total fee|money', 'Scholarship %|int', 'Instalments|int', 'Hostel needed|bool', 'Transport needed|bool'],
            'steps' => ['Counselling call', 'Invite for a demo class', 'Send the brochure and fee sheet', 'Collect the documents', 'Remind about the fee'],
            'offer' => ['BBA', 'Data science course', 'NEET batch', 'JEE batch', 'Class 11 science', 'Spoken English'], 'price' => [180000, 85000, 95000, 140000, 48000, 12000]],
        'health' => ['name' => L('Healthcare and clinics'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Patient|Patients', 'company' => 'Referring clinic|Referring clinics', 'deal' => 'Treatment plan|Treatment plans'],
            'stages' => ['Appointment booked:20:4', 'Visited:45:5', 'Estimate given:65:7', 'Date fixed:85:10'], 'won' => 'Treatment started', 'lost' => 'Did not go ahead',
            'leads' => ['Department|select|Dental, Skin, Eye, Orthopaedic, Fertility, General, Other', 'Preferred doctor|text', 'Preferred date|date', 'First visit|bool', 'Paid by|select|Self, Insurance, Company'],
            'deals' => ['Department|select|Dental, Skin, Eye, Orthopaedic, Fertility, General, Other', 'Doctor|text', 'Planned date|date', 'Insurance company|text', 'Insurance approval|select|Not needed, Asked, Approved, Refused'],
            'steps' => ['Confirm the appointment', 'Explain the estimate', 'Ask for the insurance papers', 'Reminder one day before', 'Call after the visit'],
            'offer' => ['Dental implants', 'Braces', 'Cataract surgery', 'Skin care package', 'Full body check-up', 'Knee replacement'], 'price' => [42000, 38000, 45000, 14000, 5500, 240000]],
        'it' => ['name' => L('IT and software'), 'words' => ['deal' => 'Opportunity|Opportunities', 'company' => 'Account|Accounts'],
            'stages' => ['Discovery call:15:7', 'Demo given:35:10', 'Trial running:50:14', 'Proposal sent:70:14', 'Contract check:85:14'], 'won' => 'Signed', 'lost' => 'Lost',
            'leads' => ['Users needed|int', 'Present software|text', 'Wants to start by|date', 'Decision maker|bool'],
            'deals' => ['Product|text', 'Users|int', 'Billing|select|Monthly, Yearly, One time', 'Monthly value|money', 'Renewal date|date', 'Security check|select|Not needed, Running, Passed'],
            'steps' => ['Discovery call', 'Give a demo', 'Set up the trial', 'Send the proposal', 'Go through the contract'],
            'offer' => ['HR suite', 'Billing software', 'Cloud migration', 'Mobile app', 'Support contract'], 'price' => [900000, 240000, 1600000, 750000, 360000]],
        'manufacturing' => ['name' => L('Manufacturing'), 'words' => ['lead' => 'Enquiry|Enquiries', 'company' => 'Buyer company|Buyer companies', 'deal' => 'Order|Orders'],
            'stages' => ['Specification received:15:5', 'Sample sent:35:12', 'Quotation sent:55:10', 'Price and terms:75:10', 'Purchase order awaited:90:10'], 'won' => 'Order received', 'lost' => 'Lost',
            'leads' => ['Product|text', 'Quantity|int', 'Material or grade|text', 'Drawing received|bool', 'Needed by|date'],
            'deals' => ['Product|text', 'Quantity|int', 'Unit|select|Pieces, Kg, Tonnes, Metres, Sets', 'Material or grade|text', 'Delivery date|date', 'Payment terms|select|Advance, 30 days, 45 days, 60 days, 90 days', 'Purchase order number|text'],
            'steps' => ['Ask for the drawing', 'Send a sample', 'Send the quotation', 'Plant visit', 'Follow up on the purchase order'],
            'offer' => ['Machined brackets', 'Steel flanges', 'Plastic housings', 'Packing cartons', 'Gear sets'], 'price' => [480000, 850000, 1200000, 260000, 1900000]],
        'finance' => ['name' => L('Loans, insurance and finance'), 'solo' => 1, 'words' => ['contact' => 'Client|Clients', 'company' => 'Partner company|Partner companies', 'deal' => 'Application|Applications'],
            'stages' => ['Need understood:15:4', 'Documents collected:40:7', 'Sent to the lender or insurer:60:10', 'Approved:85:7'], 'won' => 'Paid out or issued', 'lost' => 'Refused or dropped',
            'leads' => ['Product|select|Home loan, Business loan, Personal loan, Car loan, Health insurance, Life insurance, Investment', 'Amount needed|money', 'Monthly income|money', 'Work|select|Salaried, Business, Professional, Other'],
            'deals' => ['Product|select|Home loan, Business loan, Personal loan, Car loan, Health insurance, Life insurance, Investment', 'Lender or insurer|text', 'Application number|text', 'Years|int', 'Identity check|select|Open, Papers received, Done', 'Renewal date|date'],
            'steps' => ['Collect the documents', 'Check the eligibility', 'Send the application', 'Ask the lender about the status', 'Remind about the renewal'],
            'offer' => ['Home loan', 'Business loan', 'Family health cover', 'Car loan', 'Term life cover'], 'price' => [4500000, 1800000, 32000, 900000, 24000]],
        'retail' => ['name' => L('Retail and wholesale'), 'words' => ['lead' => 'Enquiry|Enquiries', 'company' => 'Dealer|Dealers', 'deal' => 'Order|Orders'],
            'stages' => ['List shared:15:4', 'Sample seen:35:7', 'Price agreed:65:7', 'Payment awaited:90:5'], 'won' => 'Order confirmed', 'lost' => 'Lost',
            'leads' => ['Products wanted|text', 'Buys as|select|Shop, Wholesaler, Online seller, Own use', 'Monthly need|text', 'Area served|text'],
            'deals' => ['Order number|text', 'Items|int', 'Discount %|int', 'Delivery date|date', 'Payment|select|Advance, On delivery, Credit', 'Sales channel|select|Shop, Wholesale, Online'],
            'steps' => ['Send the price list', 'Show the samples', 'Confirm the order', 'Ask for the payment', 'Ask for a repeat order'],
            'offer' => ['Festive stock', 'Kitchenware lot', 'Shirts lot', 'LED lights lot', 'Grocery supply'], 'price' => [340000, 180000, 220000, 150000, 90000]],
        'agency' => ['name' => L('Marketing and creative agency'), 'words' => ['contact' => 'Contact|Contacts', 'company' => 'Client|Clients', 'deal' => 'Project|Projects'],
            'stages' => ['Brief taken:15:5', 'Pitch:35:7', 'Proposal sent:55:10', 'Scope and price:75:7'], 'won' => 'Project won', 'lost' => 'Lost',
            'leads' => ['Service|select|Social media, Website, Branding, Ads, Video, SEO', 'Monthly budget|money', 'Present agency|text', 'Wants to start by|date'],
            'deals' => ['Service|select|Social media, Website, Branding, Ads, Video, SEO', 'Billing|select|Monthly, One time', 'Monthly fee|money', 'Months|int', 'Start date|date', 'Drive or brief link|url'],
            'steps' => ['Take the brief', 'Prepare the pitch', 'Send the proposal', 'Show past work', 'Agree the scope'],
            'offer' => ['Social media, 6 months', 'New website', 'Brand identity', 'Launch film', 'Ads management'], 'price' => [540000, 280000, 350000, 900000, 420000]],
        'hospitality' => ['name' => L('Hotels and banquets'), 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Guest|Guests', 'company' => 'Company or agent|Companies and agents', 'deal' => 'Booking|Bookings'],
            'stages' => ['Availability checked:20:2', 'Rate sent:40:4', 'Venue visit:60:5', 'Advance awaited:85:4'], 'won' => 'Confirmed', 'lost' => 'Lost',
            'leads' => ['Occasion|select|Stay, Wedding, Conference, Party, Group tour', 'Arrival|date', 'Departure|date', 'Guests|int', 'Rooms|int'],
            'deals' => ['Occasion|select|Stay, Wedding, Conference, Party, Group tour', 'Arrival|date', 'Departure|date', 'Rooms|int', 'Guests|int', 'Hall|text', 'Food plan|select|Room only, Breakfast, Half board, Full board', 'Advance paid|money'],
            'steps' => ['Check the availability', 'Send the rate', 'Show the hall', 'Ask for the advance', 'Food tasting'],
            'offer' => ['Wedding, main hall', 'Conference, 2 days', 'Group stay', 'Birthday party', 'Corporate offsite'], 'price' => [1200000, 480000, 160000, 65000, 750000]],
        'logistics' => ['name' => L('Transport and logistics'), 'words' => ['lead' => 'Enquiry|Enquiries', 'company' => 'Customer company|Customer companies', 'deal' => 'Contract|Contracts'],
            'stages' => ['Route and load noted:15:3', 'Rate sent:40:5', 'Trial trip:60:10', 'Terms agreed:85:7'], 'won' => 'Contract signed', 'lost' => 'Lost',
            'leads' => ['From|text', 'To|text', 'Goods|text', 'Weight (tonnes)|int', 'Trips each month|int', 'Mode|select|Road, Rail, Air, Sea'],
            'deals' => ['From|text', 'To|text', 'Mode|select|Road, Rail, Air, Sea', 'Vehicle|select|Tempo, 14 ft, 19 ft, 32 ft, Trailer, Container', 'Trips each month|int', 'Rate for each trip|money', 'Contract ends|date'],
            'steps' => ['Ask for the load details', 'Send the rate', 'Plan the trial trip', 'Agree the payment terms', 'Renew the contract'],
            'offer' => ['Pune to Delhi, weekly', 'Mumbai port containers', 'City deliveries', 'Cold chain, south', 'Warehouse and dispatch'], 'price' => [960000, 1800000, 420000, 1300000, 650000]],
        'automobile' => ['name' => L('Vehicle showroom'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Customer|Customers', 'company' => 'Fleet buyer|Fleet buyers', 'deal' => 'Vehicle sale|Vehicle sales'],
            'stages' => ['Showroom visit:20:3', 'Test drive:40:4', 'Quotation given:60:5', 'Finance and exchange:80:7'], 'won' => 'Delivered', 'lost' => 'Lost',
            'leads' => ['Model|text', 'Fuel|select|Petrol, Diesel, CNG, Electric, Hybrid', 'Old vehicle to exchange|bool', 'Finance needed|bool', 'Wants to buy by|date'],
            'deals' => ['Model|text', 'Variant and colour|text', 'Test drive done|bool', 'Old vehicle value|money', 'Finance by|text', 'Booking amount|money', 'Delivery date|date'],
            'steps' => ['Book a test drive', 'Send the on-road price', 'Check the old vehicle', 'Follow up on the loan', 'Plan the delivery'],
            'offer' => ['City hatchback', 'Family SUV', 'Electric scooter', 'Compact sedan', 'Pickup'], 'price' => [780000, 1550000, 115000, 1100000, 1250000]],
        'travel' => ['name' => L('Travel and tours'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Traveller|Travellers', 'company' => 'Corporate client|Corporate clients', 'deal' => 'Trip|Trips'],
            'stages' => ['Plan understood:15:2', 'Itinerary sent:40:4', 'Changes made:60:4', 'Advance awaited:85:3'], 'won' => 'Booked', 'lost' => 'Lost',
            'leads' => ['Destination|text', 'Travel date|date', 'Nights|int', 'Adults|int', 'Children|int', 'Trip type|select|Family, Honeymoon, Group, Business, Pilgrimage'],
            'deals' => ['Destination|text', 'Travel date|date', 'Nights|int', 'Travellers|int', 'Hotel class|select|3 star, 4 star, 5 star', 'Visa|select|Not needed, Papers awaited, Applied, Received', 'Flights included|bool'],
            'steps' => ['Send the itinerary', 'Check the hotel rates', 'Collect the passport copies', 'Ask for the advance', 'Call after the trip'],
            'offer' => ['Kerala, 6 nights', 'Dubai, 5 nights', 'Kashmir, 7 nights', 'Bali honeymoon', 'Char Dham group'], 'price' => [84000, 165000, 96000, 180000, 240000]],
        'events' => ['name' => L('Events and weddings'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Client|Clients', 'company' => 'Vendor|Vendors', 'deal' => 'Event|Events'],
            'stages' => ['First meeting:20:4', 'Theme and budget:40:7', 'Quotation sent:60:7', 'Advance awaited:85:5'], 'won' => 'Confirmed', 'lost' => 'Lost',
            'leads' => ['Event type|select|Wedding, Birthday, Corporate, Exhibition, Concert', 'Event date|date', 'Guests|int', 'Venue fixed|bool'],
            'deals' => ['Event type|select|Wedding, Birthday, Corporate, Exhibition, Concert', 'Event date|date', 'Venue|text', 'Guests|int', 'Theme|text', 'Advance paid|money'],
            'steps' => ['First meeting', 'Visit the venue', 'Send the theme board', 'Send the quotation', 'Vendor check'],
            'offer' => ['Wedding, 3 days', 'Product launch', 'Annual day', 'Birthday, garden theme', 'Exhibition stall'], 'price' => [2400000, 950000, 380000, 120000, 460000]],
        'construction' => ['name' => L('Construction and interiors'), 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Client|Clients', 'deal' => 'Project|Projects'],
            'stages' => ['Site measured:20:5', 'Design shown:40:10', 'Estimate sent:60:10', 'Agreement:85:10'], 'won' => 'Work order received', 'lost' => 'Lost',
            'leads' => ['Work type|select|New building, Interior, Renovation, Civil work, Electrical', 'Site address|text', 'Area (sq ft)|int', 'Start by|date'],
            'deals' => ['Site address|text', 'Area (sq ft)|int', 'Rate for each sq ft|money', 'Start date|date', 'Hand over date|date', 'Drawings approved|bool', 'Site engineer|text'],
            'steps' => ['Measure the site', 'Show the design', 'Send the estimate', 'Choose the materials', 'Sign the agreement'],
            'offer' => ['Office interior', '3 BHK interior', 'Factory shed', 'Shop renovation', 'Farmhouse'], 'price' => [1800000, 1250000, 6800000, 650000, 4200000]],
        'recruitment' => ['name' => L('Recruitment and staffing'), 'words' => ['contact' => 'HR contact|HR contacts', 'company' => 'Employer|Employers', 'deal' => 'Position|Positions'],
            'stages' => ['Job details taken:15:3', 'Profiles sent:35:5', 'Interviews:60:7', 'Offer made:85:7'], 'won' => 'Joined', 'lost' => 'Closed without joining',
            'leads' => ['Roles to fill|text', 'Openings|int', 'Needed by|date', 'Hiring type|select|Permanent, Contract, Bulk'],
            'deals' => ['Role|text', 'Openings|int', 'Yearly pay offered|money', 'Our fee %|int', 'Work place|text', 'Profiles sent|int', 'Joining date|date'],
            'steps' => ['Take the job details', 'Send the profiles', 'Fix the interviews', 'Follow up on the offer', 'Check the joining'],
            'offer' => ['Java developers', 'Store managers', 'Plant engineer', 'Accounts head', 'Delivery staff, bulk'], 'price' => [360000, 120000, 210000, 280000, 450000]],
        'legal' => ['name' => L('CA, legal and consulting'), 'words' => ['lead' => 'Enquiry|Enquiries', 'company' => 'Client company|Client companies', 'deal' => 'Engagement|Engagements'],
            'stages' => ['First consultation:20:5', 'Papers received:45:7', 'Fee quoted:65:7', 'Engagement letter:85:7'], 'won' => 'Engaged', 'lost' => 'Lost',
            'leads' => ['Service|select|GST and tax, Audit, Company registration, Legal case, Contract, Advice', 'Last date|date', 'Present adviser|text'],
            'deals' => ['Service|select|GST and tax, Audit, Company registration, Legal case, Contract, Advice', 'Fee type|select|Fixed, Monthly, Hourly', 'Last date|date', 'Papers received|bool', 'Person in charge|text'],
            'steps' => ['First consultation', 'Ask for the papers', 'Send the fee quote', 'Send the engagement letter', 'Remind about the last date'],
            'offer' => ['Yearly audit', 'GST filing, monthly', 'Company registration', 'Contract review', 'Tax planning'], 'price' => [180000, 60000, 25000, 40000, 95000]],
        'fitness' => ['name' => L('Gym, salon and wellness'), 'solo' => 1, 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Member|Members', 'company' => 'Corporate partner|Corporate partners', 'deal' => 'Membership|Memberships'],
            'stages' => ['Visit planned:20:3', 'Trial done:50:4', 'Plan chosen:75:4'], 'won' => 'Joined', 'lost' => 'Did not join',
            'leads' => ['Goal|select|Weight loss, Strength, Yoga, Skin and hair, Relaxation', 'Preferred time|select|Morning, Afternoon, Evening', 'Trial date|date'],
            'deals' => ['Plan|select|1 month, 3 months, 6 months, 12 months', 'Trainer|text', 'Start date|date', 'Ends on|date', 'Personal training|bool'],
            'steps' => ['Invite for a free trial', 'Call after the trial', 'Explain the plans', 'Remind about the renewal', 'Birthday offer'],
            'offer' => ['Yearly membership', '6 months membership', 'Personal training', 'Bridal package', 'Yoga, 3 months'], 'price' => [18000, 11000, 24000, 45000, 9000]],
        'solar' => ['name' => L('Solar and energy'), 'words' => ['lead' => 'Enquiry|Enquiries', 'contact' => 'Customer|Customers', 'deal' => 'Installation|Installations'],
            'stages' => ['Bill checked:15:4', 'Roof survey:35:7', 'Proposal sent:55:7', 'Loan or subsidy:75:15', 'Advance awaited:90:7'], 'won' => 'Order confirmed', 'lost' => 'Lost',
            'leads' => ['Place type|select|Home, Shop, Factory, School, Farm', 'Monthly power bill|money', 'Roof area (sq ft)|int', 'Own roof|bool'],
            'deals' => ['System size (kW)|int', 'Type|select|On grid, Off grid, Hybrid', 'Panel brand|text', 'Survey done|bool', 'Subsidy|select|Not possible, Applied, Approved', 'Installation date|date'],
            'steps' => ['Ask for the power bill', 'Plan the roof survey', 'Send the proposal', 'Follow up on the subsidy', 'Service visit'],
            'offer' => ['3 kW home system', '10 kW shop system', '100 kW factory system', 'Solar pump', 'Battery backup'], 'price' => [190000, 620000, 4800000, 340000, 160000]],
        'telecom' => ['name' => L('Internet, telecom and security'), 'words' => ['contact' => 'Customer|Customers', 'deal' => 'Connection|Connections'],
            'stages' => ['Area checked:20:3', 'Site survey:45:5', 'Quotation sent:65:5', 'Installation planned:90:5'], 'won' => 'Live', 'lost' => 'Lost',
            'leads' => ['Service|select|Broadband, Leased line, CCTV, Access control, Telephone system', 'Site address|text', 'Points needed|int'],
            'deals' => ['Service|select|Broadband, Leased line, CCTV, Access control, Telephone system', 'Speed (Mbps)|int', 'Monthly rent|money', 'Installation date|date', 'Contract ends|date', 'Yearly service|bool'],
            'steps' => ['Check the area', 'Plan the survey', 'Send the quotation', 'Plan the installation', 'Renew the contract'],
            'offer' => ['Leased line, 100 Mbps', '16 camera CCTV', 'Office broadband', 'Door access system', 'Yearly service contract'], 'price' => [420000, 185000, 36000, 140000, 75000]],
        'ngo' => ['name' => L('NGO and fundraising'), 'solo' => 1, 'words' => ['lead' => 'Prospect|Prospects', 'contact' => 'Donor|Donors', 'company' => 'Funding partner|Funding partners', 'deal' => 'Donation|Donations'],
            'stages' => ['First talk:15:7', 'Proposal shared:40:14', 'Visit to the project:60:14', 'Pledged:85:14'], 'won' => 'Received', 'lost' => 'Not given',
            'leads' => ['Interested cause|select|Education, Health, Environment, Women, Children, Relief', 'Gives as|select|Person, Company, Trust'],
            'deals' => ['Cause|select|Education, Health, Environment, Women, Children, Relief', 'Repeats|select|One time, Monthly, Yearly', 'Tax receipt sent|bool', 'Report due|date'],
            'steps' => ['Thank-you call', 'Share the proposal', 'Invite to the project', 'Send the receipt', 'Send the report'],
            'offer' => ['Girls education fund', 'Village health camp', 'Tree planting drive', 'School kits', 'Flood relief'], 'price' => [250000, 180000, 60000, 45000, 500000]],
        'other' => ['name' => L('Any other business'), 'words' => [], 'stages' => [L('Enquiry') . ':10:7', L('Meeting') . ':25:10', L('Proposal sent') . ':50:14', L('Negotiation') . ':75:14'], 'won' => L('Won'), 'lost' => L('Lost'), 'leads' => [], 'deals' => [], 'steps' => [],
            'offer' => ['Office fit-out', 'Ergonomic chairs'], 'price' => [40000, 900000]],
    ];
}
function industry(): array
{
    return industries()[org_set('industry', 'other')] ?? industries()['other'];
}

/** Are companies in use? The business type decides until the owner does. */
function has_companies(): bool
{
    return (bool) org_set('companies', empty(industry()['solo']));
}

/** Puts the words of the business type into the English phrases: "Add deal" becomes "Add admission". */
function industry_words(array $w): array
{
    $to = [];
    foreach (industry()['words'] as $k => $pair) {
        [$one, $many] = explode('|', $pair);
        $to[$k] = $one;
        $to[$k === 'company' ? 'companies' : $k . 's'] = $many;
    }
    if (!$to) return $w;
    $re = '/\b(an? )?(' . implode('|', array_keys($to)) . ')\b/i';
    foreach ($w as $key => $s) {
        if (preg_match('/your company|in the company|^Our company$|^Company details$|^Company name$|contact (you|support)/i', $key)) continue; // the business itself, or the verb
        $w[$key] = preg_replace_callback($re, function ($m) use ($to) {
            $x = $to[strtolower($m[2])];
            $up = ctype_upper($m[2][0]);
            $x = $up || preg_match('/^[A-Z]{2}/', $x) ? $x : lcfirst($x);
            return ($m[1] ? ($m[1][0] === 'A' ? 'A' : 'a') . (preg_match('/^[aeio]|^HR/i', $x) ? 'n ' : ' ') : '') . $x;
        }, $s);
    }
    return $w;
}

/** Fields, pipeline and scoring of a business type. Nothing a person made or filled is removed. */
function apply_industry(string $key, string $lang = 'en'): void
{
    $d = industries()[$key] ?? fail(L('Choose from the list.'), 422, [], ['field' => 'industry']);
    $empty = !val('SELECT id FROM deals WHERE org_id=?', [org_id()]) && !val('SELECT id FROM leads WHERE org_id=?', [org_id()]);
    if ($empty) { // nothing typed yet: leave no trace of the setup before
        q("DELETE FROM fields WHERE org_id=? AND name LIKE 'i!_%' ESCAPE '!'", [org_id()]);
        if ($old = org_set('industry_pipeline')) { q('DELETE FROM stages WHERE org_id=? AND pipeline_id=?', [org_id(), $old]); q('DELETE FROM pipelines WHERE org_id=? AND id=?', [org_id(), $old]); }
    }
    $first = '';
    foreach (['leads', 'deals'] as $m) foreach ($d[$m] as $i => $line) {
        [$label, $type, $opt] = explode('|', $line) + [2 => ''];
        $name = 'i_' . substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_'), 0, 36);
        if ($m === 'leads' && !$i) $first = "x_$name";
        if (!val('SELECT id FROM fields WHERE org_id=? AND module=? AND name=?', [org_id(), $m, $name]))
            add('fields', ['module' => $m, 'name' => $name, 'label' => $label, 'type' => $type, 'options' => js($opt === '' ? [] : array_map('trim', explode(',', $opt))), 'required' => 0, 'pos' => $i]);
    }
    $title = $key === 'other' ? t('Sales', [], $lang) : explode('|', $d['words']['deal'])[1];
    $pl = (int) val('SELECT id FROM pipelines WHERE org_id=? AND name=?', [org_id(), $title]);
    if (!$pl) {
        $pl = add('pipelines', ['name' => $title, 'pos' => $empty ? 0 : (int) val('SELECT COUNT(*) FROM pipelines WHERE org_id=?', [org_id()])]);
        foreach ([...$d['stages'], $d['won'] . ':100:0', $d['lost'] . ':0:0'] as $i => $line) {
            [$n, $c, $r] = explode(':', $line);
            add('stages', ['pipeline_id' => $pl, 'name' => t($n, [], $lang), 'kind' => $c === '100' ? 'won' : ($c === '0' ? 'lost' : 'open'), 'chance' => (int) $c, 'rot_days' => (int) $r, 'pos' => $i]);
        }
    }
    $set = ['industry' => $key, 'industry_pipeline' => $pl];
    if ($empty) {
        $set['scoring'] = default_scoring();
        // Where buyers are people, the first question of the trade says more than a company name.
        foreach ($set['scoring'] as &$r) if ($r['f'] === 'company' && !empty($d['solo']) && $first) $r['f'] = $first;
        unset($r);
    }
    save_org_set($set);
}

/** The setups this company (or, before login, this installation) may use. Set by Auxora with bin/kind.php or in config.php, never by the client. */
function kinds_open(): array
{
    $all = industries();
    $may = ($GLOBALS['ORG'] ?? null) ? org_set('kinds') : null;
    $may = $may ?: (cfg('kinds') ?: array_keys($all));
    return array_intersect_key($all, array_flip($may)) ?: ['other' => $all['other']];
}
