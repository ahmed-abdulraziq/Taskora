<?php

/*
| Importing from Excel. Under each kind: the column names of its template,
| other names a file may use for them (also), and the words its cells may
| hold, the first being the template's. Both languages are always read, so
| the lists have as many words in each.
*/
return [
    'added' => ':added added.',
    'added_skipped' => ':added added; :skipped skipped.',

    'errors' => [
        'unreadable' => 'This file can’t be read. Save it as an Excel workbook (.xlsx) or a CSV and try again.',
        'empty' => 'The file has no rows under the column names.',
        'too_many' => 'A file can have up to :max rows. Split it into smaller files.',
        'too_big' => 'There is too much text in this file. Split it into smaller files.',
        'no_header' => 'No “:column” column was found. The first line should name the columns, as in the template.',
    ],

    'clients' => [
        'columns' => [
            'name' => 'Name',
            'contact_name' => 'Contact person',
            'contact_email' => 'Contact email',
            'notes' => 'Notes',
            'legal_name' => 'Registered name',
            'tax_number' => 'Tax number',
            'registration_number' => 'Commercial registration',
            'street' => 'Street',
            'city' => 'City',
            'postal_code' => 'Postal code',
        ],
        'also' => [
            'name' => ['Client', 'Client name', 'Customer', 'Customer name', 'Company'],
            'contact_name' => ['Contact', 'Contact name'],
            'contact_email' => ['Email', 'E-mail'],
            'notes' => ['Note', 'Comments'],
            'tax_number' => ['VAT number', 'VAT'],
            'registration_number' => ['CR', 'CR number'],
        ],
        'errors' => [
            'taken' => 'There is already a client with this name.',
            'twice' => 'This name is in the file twice.',
        ],
        'example' => [
            'name' => 'Example Trading Co.',
            'contact' => 'Sara Ahmed',
            'city' => 'Riyadh',
            'other' => 'Example Clinic',
        ],
    ],

    'items' => [
        'columns' => [
            'name' => 'Name',
            'kind' => 'Type',
            'sku' => 'Code',
            'unit' => 'Unit',
            'price' => 'Price before tax',
            'tax_rate' => 'Tax %',
            'description' => 'Description',
            'quantity' => 'Quantity in stock',
            'unit_cost' => 'Cost of one',
        ],
        'also' => [
            'name' => ['Item', 'Product', 'Item name', 'Product name', 'Service'],
            'kind' => ['Kind', 'Category'],
            'sku' => ['SKU', 'Item code', 'Barcode'],
            'price' => ['Price', 'Unit price', 'Selling price'],
            'tax_rate' => ['Tax', 'VAT', 'VAT %'],
            'quantity' => ['Quantity', 'Qty', 'Stock'],
            'unit_cost' => ['Cost', 'Unit cost', 'Purchase price'],
        ],
        'kinds' => [
            'service' => ['Service', 'Services'],
            'product' => ['Product', 'Products', 'Goods', 'Item'],
        ],
        'errors' => [
            'kind' => 'The type is Service or Product.',
            'taken' => 'There is already an item with this name.',
            'twice' => 'This name is in the file twice.',
            'sku_taken' => 'There is already an item with this code.',
            'sku_twice' => 'This code is in the file twice.',
            'quantity_of_service' => 'Only a product has a quantity.',
            'cost_required' => 'Write what one cost, for its quantity to have a value.',
        ],
        'example' => [
            'service' => 'Example consulting',
            'product' => 'Example screen',
            'hour' => 'hour',
            'piece' => 'piece',
        ],
    ],

    'tasks' => [
        'columns' => [
            'title' => 'Title',
            'description' => 'Description',
            'status' => 'Status',
            'assignees' => 'Assignees',
            'priority' => 'Priority',
            'type' => 'Type',
            'starts_on' => 'Start date',
            'due_on' => 'Due date',
            'estimate_hours' => 'Estimate (hours)',
            'story_points' => 'Story points',
            'labels' => 'Labels',
        ],
        'also' => [
            'title' => ['Task', 'Name', 'Task name', 'Summary', 'Card name'],
            'description' => ['Details', 'Notes', 'Card description'],
            'status' => ['List', 'Section', 'List name', 'Section/Column'],
            'assignees' => ['Assignee', 'Assigned to', 'Owner', 'Members', 'Assignee email'],
            'type' => ['Issue type', 'Kind'],
            'starts_on' => ['Start', 'Starts on'],
            'due_on' => ['Due', 'Deadline', 'End date'],
            'estimate_hours' => ['Estimate', 'Hours'],
            'story_points' => ['Points', 'Story point estimate'],
            'labels' => ['Label', 'Tags'],
        ],
        'statuses' => [
            'todo' => ['To do', 'Todo', 'New', 'Open', 'Backlog', 'Not started'],
            'in_progress' => ['In progress', 'Doing', 'Started'],
            'review' => ['Under review', 'Review', 'In review', 'Testing'],
            'done' => ['Done', 'Completed', 'Complete', 'Closed', 'Finished'],
        ],
        'priorities' => [
            'low' => ['Low', 'Lowest'],
            'medium' => ['Medium', 'Normal'],
            'high' => ['High', 'Important'],
            'urgent' => ['Urgent', 'Highest', 'Critical'],
        ],
        'types' => [
            'feature' => ['Feature', 'Task', 'Story'],
            'bug' => ['Bug', 'Defect', 'Issue'],
            'chore' => ['Chore', 'Routine'],
            'spike' => ['Spike', 'Research'],
        ],
        'errors' => [
            'taken' => 'The project already has a task with this title.',
            'status' => 'The project has no status with this name.',
            'priority' => 'The priority is Low, Medium, High or Urgent.',
            'type' => 'The type is Feature, Bug, Chore or Spike.',
            'person' => 'An assignee isn’t an active member of the company. Use their email or full name.',
            'person_twice' => 'Two members have this name. Use the email.',
            'people_many' => 'A task can have up to 20 assignees.',
            'label' => 'The project has no label with this name.',
        ],
        'example' => [
            'first' => 'Example: design the home page',
            'second' => 'Example: write the contact page',
        ],
    ],
];
