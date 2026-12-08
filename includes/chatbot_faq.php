<?php
// includes/chatbot_faq.php - the FAQ knowledge base. Edit answers here; no other file needs to change.
//
// 'for'     : audiences that can see the entry. '*' = everyone.
//             Audiences: guest, family (parent/student), admissions, treasury, registrar,
//             principal, guidance, faculty, ict_head (ICT Head inherits every staff entry).
// 'q'       : the chip label.   'a': the answer (**bold**, "- " bullets, "1. " lists are supported).
// 'link'    : optional "open page" button: ['Label', 'path/from/site/root.php'] or per-audience map.
// 'related' : follow-up chips shown after the answer.   'kw': keywords for the offline fallback matcher.
// Placeholders filled from the database: {{sy}} {{enrollment}} {{grades}} {{scholarships}} {{plan}}

return [
'contact' => "- Email: hrski90@gmail.com\n- Phone: 273406933\n- Address: Franville 5 Subd, Lot 7 Ipil St, Caloocan, 1400 Metro Manila\n- Facebook: https://www.facebook.com/HRSKRedeemers",

'starters' => [
    'guest'      => ['how_to_enroll', 'school_year', 'docs', 'pay_steps', 'scholarships', 'contact'],
    'family'     => ['how_to_enroll', 'docs', 'app_status', 'pay_steps', 'scholarships', 'contact'],
    'admissions' => ['adm_review', 'adm_reject', 'interviews_manage', 'forgot_password_staff', 'contact'],
    'treasury'   => ['tre_verify', 'tre_onsite', 'fees', 'announce_post', 'forgot_password_staff', 'contact'],
    'registrar'  => ['reg_records', 'sections', 'curriculum', 'teaching_load', 'announce_post', 'forgot_password_staff'],
    'principal'  => ['fees', 'scholar_programs', 'scholar_review', 'school_year_admin', 'sections', 'announce_post'],
    'guidance'   => ['interviews_manage', 'announce_post', 'forgot_password_staff', 'what_is', 'contact'],
    'faculty'    => ['fac_classes', 'fac_grades', 'announce_post', 'forgot_password_staff', 'contact'],
    'ict_head'   => ['ict_add_user', 'ict_reset_pw', 'ict_link_child', 'school_year_admin', 'ict_deactivate', 'announce_post'],
],

'entries' => [

// ---------- Everyone ----------
['id'=>'what_is','for'=>['*'],'q'=>'What is RedeemerHub?',
 'a'=>"RedeemerHub is the online enrollment system of Holy Redeemer School of Kalookan (HRSK). Parents register a child, upload requirements, track the application, pay fees, and view grades and the Certificate of Registration. School staff use it to review applications, verify payments, manage sections, and encode grades.",
 'related'=>['how_to_enroll','contact'],'kw'=>'redeemerhub what system about purpose'],

['id'=>'contact','for'=>['*'],'q'=>'How do I contact the school?',
 'a'=>"You can reach HRSK here:\n{{contact}}",'kw'=>'contact email phone number address facebook reach call office'],

['id'=>'ai_limits','for'=>['*'],'q'=>'Can you check my account?',
 'a'=>"No. I only answer general questions, so I can't see your application, payments, grades, or any account details. Please don't share passwords or personal details with me. Your own records are on the pages in your account, and the school can help with anything specific:\n{{contact}}",
 'kw'=>'check my account status application see my record look up'],

['id'=>'school_year','for'=>['*'],'q'=>'Is enrollment open?',
 'a'=>"{{enrollment}}",
 'link'=>['guest'=>['Create an account','signup.php'],'family'=>['Open Enrollment','student/enrollment.php']],
 'related'=>['how_to_enroll','docs'],'kw'=>'open closed when enrollment period dates deadline schedule start end school year'],

// ---------- Guests + families ----------
['id'=>'how_to_enroll','for'=>['guest','family'],'q'=>'How do I enroll?',
 'a'=>"Enrolling takes five steps:\n1. **Registration Form** - create a parent/guardian account, then fill in your child's details.\n2. **Documents** - upload the required documents on the Requirements page, then press Submit Application.\n3. **Assessment** - Admissions reviews your application. Grade 11/12 applicants also have a short career interview.\n4. **Payment** - pay by BDO bank transfer or GCash, then upload your proof of payment.\n5. **Confirmation** - once Treasury verifies your first payment, your child is officially enrolled.",
 'link'=>['guest'=>['Create an account','signup.php'],'family'=>['Open Enrollment','student/enrollment.php']],
 'related'=>['docs','school_year','pay_steps'],'kw'=>'enroll enrollment how apply steps process register start'],

['id'=>'who_signs_up','for'=>['guest'],'q'=>'Who can create an account?',
 'a'=>"Sign-up is for parents and legal guardians. You'll register your child, upload documents, and pay from your parent account. If you're a student who needs an account, please contact the school.\n{{contact}}",
 'link'=>['Create an account','signup.php'],'related'=>['how_to_enroll'],'kw'=>'account sign up signup create register who parent student'],

['id'=>'cant_login','for'=>['guest','family'],'q'=>"I can't sign in",
 'a'=>"Check that your email and password are correct. If you're not sure, use **Forgot Password?** on the sign-in page. If you see a message that your account is deactivated, contact the school's ICT office:\n{{contact}}",
 'link'=>['guest'=>['Go to Sign In','login.php']],'related'=>['forgot_password'],'kw'=>'sign in login log in cannot cant deactivated locked access'],

['id'=>'forgot_password','for'=>['guest','family'],'q'=>'I forgot my password',
 'a'=>"Click **Forgot Password?** on the sign-in page, enter your email, and follow the instructions (check your spam folder too). If nothing arrives, contact the school's ICT office:\n{{contact}}",
 'link'=>['guest'=>['Forgot Password','forgotpassword.php']],'kw'=>'forgot password reset change lost'],

['id'=>'docs','for'=>['guest','family'],'q'=>'What documents do I need?',
 'a'=>"Required:\n- Birth Certificate (PSA)\n- Report Card (Form 138)\n- Certificate of Good Moral\n- ESC Form\n- Form 137/SF 10\nOptional: a Waiver Request of Document (a request letter to waive a required document).\nFiles must be PDF, JPG, or PNG, up to 5MB each.",
 'link'=>['family'=>['Open Requirements','student/requirements.php']],
 'related'=>['submit_app','upload_rules'],'kw'=>'documents requirements papers birth certificate form 138 137 good moral esc waiver upload needed'],

['id'=>'grade_levels','for'=>['guest','family'],'q'=>'What grade levels do you accept?',
 'a'=>"HRSK offers Kindergarten to Grade 12.\n{{grades}}",'related'=>['shs_clusters'],'kw'=>'grade levels kindergarten elementary junior senior high school offer'],

['id'=>'shs_clusters','for'=>['guest','family'],'q'=>'How do SHS clusters work?',
 'a'=>"Grade 11 and 12 applicants don't pick a strand on the form. Instead, you enter your intended college course or career. After your application is submitted, the school schedules a short career interview and assigns the cluster that fits best.",
 'related'=>['shs_interview'],'kw'=>'shs senior high strand cluster track course career abm stem humss'],

['id'=>'tuition','for'=>['guest','family'],'q'=>'How much is tuition?',
 'a'=>"Tuition depends on the grade level, so I can't give one figure. After you save the Registration Form, the **Payments** page shows the full fee breakdown and your installment schedule. Uniform and book price lists are posted there too when available. For a quote before registering, contact the school:\n{{contact}}",
 'link'=>['family'=>['Open Payments','student/payments.php']],'related'=>['payment_plan','pay_steps'],'kw'=>'tuition fee fees cost price how much amount magkano'],

['id'=>'payment_plan','for'=>['guest','family'],'q'=>'How does the payment plan work?',
 'a'=>"Tuition is paid in installments. The first installment is the downpayment; once Treasury verifies it, your child is officially enrolled.\n{{plan}}",
 'related'=>['pay_steps','payment_status'],'kw'=>'payment plan installment downpayment schedule due'],

['id'=>'pay_steps','for'=>['guest','family'],'q'=>'How do I pay?',
 'a'=>"RedeemerHub doesn't process payments itself. You pay through an authorized channel, then upload proof:\n1. Open **Payments** and click **Upload** on the installment you're paying.\n2. Choose **Bank Transfer** (BDO) or **GCash** and scan the QR code.\n3. Enter the reference number and upload your proof (PDF, JPG, or PNG, max 5MB).\n4. Treasury reviews it and updates the status.",
 'link'=>['family'=>['Open Payments','student/payments.php']],
 'related'=>['payment_status','payment_locked'],'kw'=>'pay payment gcash bank bdo transfer proof reference upload'],

['id'=>'scholarships','for'=>['guest','family'],'q'=>'Are scholarships available?',
 'a'=>"Yes. After saving the Registration Form, open **Apply for Scholarship**, pick a program, and attach its required documents (PDF, JPG, or PNG, max 5MB).\nCurrent programs:\n{{scholarships}}\nThe school informs applicants of the decision, and the status also shows on that page.",
 'link'=>['family'=>['Apply for Scholarship','student/scholarship.php']],'kw'=>'scholarship discount financial aid apply grant'],

// ---------- Parents / students ----------
['id'=>'registration_form','for'=>['family'],'q'=>'What do I need for the Registration Form?',
 'a'=>"Have these ready:\n- Student: 12-digit LRN, full name, birth date, sex, religion, address, incoming grade level\n- Education: last school attended, school address, general average\n- Family: at least one parent or guardian (a father or mother also needs an occupation). Contact numbers are 11 digits.\n- Grade 11/12: intended college course or career\nClick **Save Record**. The form stays a draft until you upload documents and submit on the Requirements page.",
 'link'=>['Open Enrollment','student/enrollment.php'],'related'=>['lrn','submit_app'],'kw'=>'registration form fields fill lrn details save record'],

['id'=>'lrn','for'=>['family'],'q'=>'My LRN says it is already registered',
 'a'=>"The LRN is the 12-digit Learner Reference Number. Each LRN can be registered only once. Double-check the digits first. If it's correct and it's your child, contact the school's ICT office so the existing record can be linked to your account:\n{{contact}}",
 'related'=>['multiple_children'],'kw'=>'lrn already registered duplicate learner reference number'],

['id'=>'multiple_children','for'=>['family'],'q'=>'Can I enroll more than one child?',
 'a'=>"Yes. Use the children panel at the bottom of the **Enrollment** page to add another child or switch between children. Each child has their own form, documents, and payments.",
 'link'=>['Open Enrollment','student/enrollment.php'],'kw'=>'more than one multiple children siblings switch child add another'],

['id'=>'submit_app','for'=>['family'],'q'=>'How do I submit my application?',
 'a'=>"1. Save the Registration Form.\n2. On **Requirements**, upload every required document.\n3. Press **Submit Application**.\nAdmissions only sees your application after you submit it, and the button stays disabled until all required documents are uploaded.",
 'link'=>['Open Requirements','student/requirements.php'],'related'=>['app_status','upload_rules'],'kw'=>'submit application send admissions requirements button disabled'],

['id'=>'upload_rules','for'=>['family'],'q'=>'What files can I upload?',
 'a'=>"PDF, JPG, or PNG, up to 5MB per file. On the Requirements page you can **View**, **Replace**, or **Remove** each upload. Changing or removing a document after you've submitted can send your application back for review, so only do it if Admissions asks.",
 'kw'=>'file type size upload pdf jpg png 5mb replace remove'],

['id'=>'app_status','for'=>['family'],'q'=>'What do application statuses mean?',
 'a'=>"- **Draft** - saved but not submitted yet.\n- **Under review** - submitted; Admissions is reviewing it.\n- **Approved** - you can continue to assessment and payment.\n- **Returned** - Admissions sent it back with a reason. Fix it and submit again.",
 'related'=>['app_returned','assessment'],'kw'=>'status draft submitted review approved rejected returned pending'],

['id'=>'app_returned','for'=>['family'],'q'=>'My application was returned. What now?',
 'a'=>"Open **Enrollment**: the reason from Admissions is shown at the top. Fix the form or documents it mentions, then go to **Requirements** and resubmit.",
 'link'=>['Open Enrollment','student/enrollment.php'],'kw'=>'returned rejected denied fix resubmit reason'],

['id'=>'assessment','for'=>['family'],'q'=>'What happens at Assessment?',
 'a'=>"Admissions reviews your application and documents. Grade 11/12 applicants also have a short career interview so the school can assign the best cluster. Everything is shown on the **Assessment** page.",
 'link'=>['Open Assessment','student/assessment.php'],'related'=>['shs_interview','payment_locked'],'kw'=>'assessment review admissions next step after submit'],

['id'=>'shs_interview','for'=>['family'],'q'=>'How does the SHS interview work?',
 'a'=>"After your Grade 11/12 application is submitted, the school sets an interview day. The schedule (date, time, venue, and any note) appears on the **Assessment** page. Bring the student and a parent or guardian. If you can't make it, contact the school for a new slot. Payment opens after the interview is done.",
 'link'=>['Open Assessment','student/assessment.php'],'kw'=>'interview career schedule shs grade 11 12 appointment'],

['id'=>'payment_locked','for'=>['family'],'q'=>"Why can't I upload a payment?",
 'a'=>"Payment unlocks only after all of these are done:\n- The Registration Form is saved\n- All required documents are uploaded and the application is submitted\n- Admissions has approved it\n- For Grade 11/12, the career interview is completed\n- The school has set the tuition fees for the grade level\nThe Payments page tells you which one is still missing.",
 'link'=>['Open Payments','student/payments.php'],'kw'=>'cannot cant upload payment locked disabled why unlock'],

['id'=>'payment_status','for'=>['family'],'q'=>'What do payment statuses mean?',
 'a'=>"- **Pending** - Treasury hasn't reviewed your proof yet.\n- **Verified** - the payment is confirmed.\n- **Rejected** - Treasury returned it. The reason shows on the Payments page, so upload a new proof.\nYour full history is in the **Payment Log**.",
 'link'=>['Payment Log','student/payment_log.php'],'related'=>['enrolled_confirm'],'kw'=>'payment status pending verified rejected log history'],

['id'=>'enrolled_confirm','for'=>['family'],'q'=>'How do I know I am enrolled?',
 'a'=>"Your child is officially enrolled once Treasury verifies the first installment (downpayment). The Payments page then shows an 'Officially enrolled' notice and the Certificate of Registration becomes available.",
 'related'=>['cor','grades'],'kw'=>'enrolled confirmation confirmed officially done complete'],

['id'=>'cor','for'=>['family'],'q'=>'Where is my Certificate of Registration?',
 'a'=>"Open **Certificate of Registration** in the menu. It appears once your child is enrolled and shows the subjects, fee assessment, payment schedule, and an official receipt for verified payments. Use Print / Save as PDF to keep a copy. It's valid once signed by the Registrar.",
 'link'=>['Open Certificate','student/certificate.php'],'kw'=>'certificate registration cor receipt print pdf'],

['id'=>'enrollment_closed','for'=>['family'],'q'=>'Enrollment is closed. Can I still apply?',
 'a'=>"When enrollment is closed, you can't start or submit a new application. Applications that were already submitted can still continue with uploads, review, and payment. For special cases, contact the school:\n{{contact}}",
 'related'=>['school_year'],'kw'=>'closed late deadline ended cannot apply still'],

['id'=>'scholarship_status','for'=>['family'],'q'=>'How will I know about my scholarship?',
 'a'=>"Check the status badge (Pending, Approved, or Rejected) on the **Apply for Scholarship** page. The school informs applicants directly, and Treasury can tell you how an approved scholarship affects your balance.",
 'link'=>['Apply for Scholarship','student/scholarship.php'],'kw'=>'scholarship status approved result decision discount balance'],

['id'=>'grades','for'=>['family'],'q'=>'Where can I see grades?',
 'a'=>"Open **Grades** under Academics. Grades appear once your child is enrolled and teachers post them. There are three terms, the final grade is the average of the three, and the passing grade is 75.",
 'link'=>['Open Grades','student/grades.php'],'kw'=>'grades report card marks term final passing'],

['id'=>'announcements_view','for'=>['family'],'q'=>'Where are school announcements?',
 'a'=>"Open **Announcements** under Resources for school updates and reminders.",
 'link'=>['Open Announcements','shared/announcements.php'],'kw'=>'announcements news updates reminders'],

// ---------- Staff: shared ----------
['id'=>'forgot_password_staff','for'=>['admissions','treasury','registrar','principal','guidance','faculty'],'q'=>'I forgot my password',
 'a'=>"Ask the ICT Head to reset it from **User Management** (Employees tab, Reset password).",'kw'=>'forgot password reset change lost'],

['id'=>'announce_post','for'=>['treasury','registrar','principal','guidance','faculty','ict_head'],'q'=>'How do I post an announcement?',
 'a'=>"Open **Announcements** and click **+ New Announcement**. Add a title and body, choose a category (Enrollment, Scholarship, Finance, General) and an audience (Everyone, Students Only, Staff Only), and pin it if needed. Admissions staff can read announcements but can't post.",
 'link'=>['Open Announcements','shared/announcements.php'],'kw'=>'announcement post new pin audience'],

// ---------- Admissions ----------
['id'=>'adm_review','for'=>['admissions'],'q'=>'How do I review an application?',
 'a'=>"1. Open **Applications Review** (search by name or LRN, or filter by status). 'Pending' means submitted and waiting.\n2. Click **Review Application** and open every uploaded document.\n3. Tick the confirmation box that you reviewed the documents.\n4. Click **Approve Application** or **Reject Application**.",
 'link'=>['Open Applications Review','admissions/admissions.php'],'related'=>['adm_reject'],'kw'=>'review approve application pending documents'],

['id'=>'adm_reject','for'=>['admissions'],'q'=>'What happens when I reject one?',
 'a'=>"A reason is required (choosing 'Other' also needs a short note). The parent sees your reason on their Enrollment page, fixes the form or documents, and resubmits, which puts it back in your Pending list.",
 'related'=>['adm_review'],'kw'=>'reject return reason note parent resubmit'],

['id'=>'interviews_manage','for'=>['guidance','admissions','principal'],'q'=>'How do I manage SHS interviews?',
 'a'=>"Open **SHS Interviews**:\n1. **Add interview day**: date, start/end time, venue, optional capacity and note.\n2. **Book** applicants from the Needs schedule tab into a day (you can move or unbook them later).\n3. **Record result**: choose the assigned cluster and optional notes. Walk-ins can get a result without booking.\nIf the student is already in a section, the cluster can't be changed until they're removed from it. Parents see the schedule on their Assessment page.",
 'link'=>['Open SHS Interviews','guidance/interviews.php'],'kw'=>'interview schedule book result cluster shs walk-in guidance'],

// ---------- Treasury / finance ----------
['id'=>'tre_verify','for'=>['treasury'],'q'=>'How do I verify a payment?',
 'a'=>"Open **Payment Verification**, click **View Proof**, then **Verify** or **Reject**. Rejecting needs a reason ('Other' also needs a note). Any note you add is visible to the parent. Verifying the first installment marks the student as enrolled.",
 'link'=>['Open Payment Verification','treasury/payment_verification.php'],'related'=>['tre_onsite'],'kw'=>'verify payment proof reject approve treasury pending'],

['id'=>'tre_onsite','for'=>['treasury'],'q'=>'How do I record an on-site payment?',
 'a'=>"Open **Payment Transactions** and click **+ Add Payment**. Pick the student (approved applications only), the installment, the method (Cash, Check, Bank Transfer, BDO, BPI, or GCash), and the amount. A reference number is required for every method except Cash. A receipt scan is optional (PDF, JPG, or PNG, max 5MB). It's saved as verified right away.",
 'link'=>['Open Payment Transactions','treasury/payment_transactions.php'],'kw'=>'record onsite on-site cash walk-in add payment receipt'],

['id'=>'fees','for'=>['treasury','principal'],'q'=>'How do I set up fees?',
 'a'=>"Open **Fees & Scholarships** then **Fee Schedule**. Add fee lines (Tuition, Books, or Uniform) per grade level or for all grades. Under the payment plan, the installment percentages must total exactly 100%. The first installment is the downpayment that enrolls the student once verified. You can also upload Uniform and Books price list PDFs for parents.",
 'link'=>['Open Fee Schedule','finance/fee_schedule.php'],'kw'=>'fees fee schedule tuition books uniform installment plan percent price list'],

// ---------- Principal ----------
['id'=>'scholar_programs','for'=>['principal'],'q'=>'How do I manage scholarship programs?',
 'a'=>"Open **Fees & Scholarships** then **Scholarship Programs**. Add a program with a title, status (active or inactive), optional deadline and tags, then list the documents applicants must upload. Inactive programs disappear from the families' list. A requirement can't be removed once someone has uploaded a file for it.",
 'link'=>['Open Scholarship Programs','finance/scholarship_programs.php'],'kw'=>'scholarship programs add edit requirements active inactive'],

['id'=>'scholar_review','for'=>['principal'],'q'=>'How do I review scholarship applications?',
 'a'=>"Open **Fees & Scholarships** then **Applications**, click **Review**, check each uploaded requirement, tick the review box, and **Approve** or **Reject**. The system doesn't notify the applicant, so inform them separately.",
 'link'=>['Open Applications','finance/scholarships.php'],'kw'=>'scholarship applications review approve reject'],

['id'=>'school_year_admin','for'=>['principal','ict_head'],'q'=>'How do I open or close enrollment?',
 'a'=>"Open **School Years**. Create the year if needed, set it as current, then turn the enrollment switch on or off. You can also set opens/closes dates. Enrollment is open only when the switch is on and today is inside that window. When closed, parents can't start or submit new applications.",
 'link'=>['Open School Years','ict/school_years.php'],'kw'=>'school year open close enrollment switch window current'],

// ---------- Registrar (+ principal) ----------
['id'=>'reg_records','for'=>['registrar'],'q'=>'How do I set a student number or status?',
 'a'=>"Open **Student Records**, click **View Record**, then use **Set Student Number** or **Update Status** (pending, enrolled, transferred, dropped out, graduated). **Enrolled Students** lists this year's enrolled students and links to each COR.",
 'link'=>['Open Student Records','registrar/student_records.php'],'kw'=>'student number status records enrolled students update'],

['id'=>'sections','for'=>['registrar','principal'],'q'=>'How do I create sections?',
 'a'=>"Open **Sections** and add a section (unique name per school year, grade level, strand for SHS, optional adviser). Open a section to add students manually, or use **Auto-assign** to place unplaced enrolled students into the smallest matching section. Grade and strand can't change once a section has students.",
 'link'=>['Open Sections','registrar/sections.php'],'related'=>['teaching_load'],'kw'=>'sections create assign adviser students auto-assign'],

['id'=>'curriculum','for'=>['registrar','principal'],'q'=>'How do I manage the curriculum?',
 'a'=>"Open **Curriculum**. Add subjects, then pick which subjects belong to each grade level (and cluster for SHS) and save. Subjects with grades can only be deactivated, not deleted. Students see these subjects on their Certificate of Registration.",
 'link'=>['Open Curriculum','registrar/curriculum.php'],'kw'=>'curriculum subjects grade level cluster strand'],

['id'=>'teaching_load','for'=>['registrar','principal'],'q'=>'How do I assign teachers?',
 'a'=>"Open **Teaching Load**, choose a section, assign an active faculty member to each subject, and save. Teachers then see those classes under **My Classes**.",
 'link'=>['Open Teaching Load','registrar/teaching_load.php'],'kw'=>'teaching load assign teacher faculty subject section'],

// ---------- Faculty ----------
['id'=>'fac_classes','for'=>['faculty'],'q'=>'Where are my classes?',
 'a'=>"Open **My Classes**. **Advisory** lists sections you advise and **Subjects I Teach** lists your subject loads. Each has a roster, and subject loads have an **Encode grades** button.",
 'link'=>['Open My Classes','faculty/my_classes.php'],'related'=>['fac_grades'],'kw'=>'classes roster advisory subjects teach'],

['id'=>'fac_grades','for'=>['faculty'],'q'=>'How do I encode grades?',
 'a'=>"From **My Classes**, click **Encode grades** on a subject, pick the term (1st, 2nd, or 3rd), and enter grades from 0 to 100 for each enrolled student. A blank entry removes a saved grade, and invalid entries are skipped with an error while the rest still save. You can edit grades later.",
 'link'=>['Open My Classes','faculty/my_classes.php'],'kw'=>'grades encode enter term quarter score'],

// ---------- ICT Head ----------
['id'=>'ict_add_user','for'=>['ict_head'],'q'=>'How do I add an employee?',
 'a'=>"Open **User Management** and click add on the **Employees** tab. First name, last name, a unique email, a role, and a temporary password (8+ characters) are required. Employee number and an 11-digit phone are optional.",
 'link'=>['Open User Management','ict/user_management.php'],'related'=>['ict_reset_pw'],'kw'=>'add employee staff user create account role'],

['id'=>'ict_reset_pw','for'=>['ict_head'],'q'=>'How do I reset a password?',
 'a'=>"In **User Management** > **Employees**, use **Reset password** on the employee's row and give them the new temporary password.",
 'link'=>['Open User Management','ict/user_management.php'],'kw'=>'reset password employee temporary'],

['id'=>'ict_deactivate','for'=>['ict_head'],'q'=>'How do I deactivate an account?',
 'a'=>"In **User Management**, use **Deactivate** on the employee or on the Parent / Student account. They're blocked from signing in but their history is kept, and you can **Reactivate** later. You can't deactivate yourself.",
 'link'=>['Open User Management','ict/user_management.php'],'kw'=>'deactivate reactivate disable account block'],

['id'=>'ict_link_child','for'=>['ict_head'],'q'=>'How do I link a child to a parent account?',
 'a'=>"In **User Management** > **Parent / Student Accounts**, click **Manage Children** on the account, enter the child's LRN, pick the relationship, and link. You can unlink there too.",
 'link'=>['Open User Management','ict/user_management.php'],'kw'=>'link child parent lrn manage children unlink'],

],
];
