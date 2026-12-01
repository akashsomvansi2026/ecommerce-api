<?php

declare(strict_types=1);

return [
    'skills' => [
        'Skills', 'Skill', 'SortOrder ASC', [
            'Name' => ['required', 100, null],
            'Category' => ['required', 100, null],
            'ProficiencyLevel' => ['percent', 0, 0],
            'SortOrder' => ['int', 0, 0],
        ],
    ],
    'education' => [
        'Educations', 'Education', 'StartDate DESC', [
            'Institution' => ['required', 200, null],
            'Degree' => ['required', 100, null],
            'FieldOfStudy' => ['string', 100, ''],
            'StartDate' => ['date', 0, null],
            'EndDate' => ['?date', 0, null],
            'Grade' => ['?string', 100, null],
            'Description' => ['?string', 2000, null],
            'Location' => ['?string', 200, null],
        ],
    ],
    'experience' => [
        'Experiences', 'Experience', 'StartDate DESC', [
            'Company' => ['required', 200, null],
            'Position' => ['required', 100, null],
            'Description' => ['required', 5000, null],
            'StartDate' => ['date', 0, null],
            'EndDate' => ['?date', 0, null],
            'Location' => ['?string', 200, null],
            'IsCurrent' => ['bool', 0, false],
        ],
    ],
    'certifications' => [
        'Certifications', 'Certification', 'IssueDate DESC', [
            'Title' => ['required', 200, null],
            'Issuer' => ['required', 200, null],
            'IssueDate' => ['date', 0, null],
            'ExpiryDate' => ['?date', 0, null],
            'CredentialUrl' => ['?url', 500, null],
            'ImageUrl' => ['?url', 500, null],
        ],
    ],
    'services' => [
        'ServiceOfferings', 'Service', 'SortOrder ASC', [
            'Title' => ['required', 200, null],
            'Description' => ['required', 2000, null],
            'Icon' => ['?string', 100, null],
            'SortOrder' => ['int', 0, 0],
        ],
    ],
    'testimonials' => [
        'Testimonials', 'Testimonial', 'SortOrder ASC', [
            'AuthorName' => ['required', 100, null],
            'AuthorRole' => ['required', 200, null],
            'Text' => ['required', 2000, null],
            'AvatarUrl' => ['?url', 500, null],
            'SortOrder' => ['int', 0, 0],
        ],
    ],
    'blog' => [
        'BlogPosts', 'Blog post', 'PublishedDate DESC', [
            'Title' => ['required', 200, null],
            'Content' => ['required', 10000, null],
            'ImageUrl' => ['?url', 500, null],
            'Category' => ['string', 100, ''],
            'VideoId' => ['?string', 100, null],
            'PublishedDate' => ['date', 0, null],
        ],
    ],
    'projects' => [
        'Projects', 'Project', 'StartDate DESC', [
            'Title' => ['required', 200, null],
            'Description' => ['required', 2000, null],
            'ImageUrl' => ['?url', 500, null],
            'GitHubUrl' => ['?url', 500, null],
            'LiveDemoUrl' => ['?url', 500, null],
            'Status' => ['string', 50, 'Active'],
            'IsFeatured' => ['bool', 0, false],
            'StartDate' => ['date', 0, null],
            'EndDate' => ['?date', 0, null],
            'Technologies' => ['list', 100, []],
        ],
    ],
];
