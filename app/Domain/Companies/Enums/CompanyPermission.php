<?php

namespace App\Domain\Companies\Enums;

/**
 * Things a member can be allowed to do inside a company.
 *
 * Roles map to these in CompanyRole::permissions(). Policies check
 * permissions, never role names, so custom roles (Phase 5) can plug in
 * later without touching the policies.
 */
enum CompanyPermission: string
{
    case UpdateCompany = 'company.update';
    case DeleteCompany = 'company.delete';
    // Download everything the company holds as a ZIP (H16).
    case ExportData = 'company.export';
    case TransferOwnership = 'company.transfer';
    case ViewMembers = 'members.view';
    case InviteMembers = 'members.invite';
    case ManageMembers = 'members.manage';
    case ManageDepartments = 'departments.manage';
    case CreateProjects = 'projects.create';
    case ViewAllProjects = 'projects.view-all';
    // Edit any project, its members, statuses and tasks, without being its lead.
    case ManageAllProjects = 'projects.manage-all';
    case DeleteProjects = 'projects.delete';
    case ManageTeams = 'teams.manage';
    case ViewReports = 'reports.view';
    // See everyone's time, approve any timesheet and reopen approved weeks.
    case ManageTimesheets = 'timesheets.manage';
    case ViewUsage = 'usage.view';
    // Manage every company, department and project folder (not restricted
    // ones or anyone's My files), the file access log and file sharing settings.
    case ManageFiles = 'files.manage';
    // Organize meetings with anyone, and edit or cancel any meeting.
    case ManageMeetings = 'meetings.manage';
    // Chat settings, archiving any public room and removing messages in public rooms.
    // Never reading direct messages or private rooms.
    case ManageChat = 'chat.manage';
    // The audit log: role changes, removed members, deleted projects, shares (H10).
    case ViewAuditLog = 'audit.view';
    // The company's clients (T-508): add, rename, archive.
    case ManageClients = 'clients.manage';
    // The jobs page, and everyone who applied.
    case ManageHiring = 'hiring.manage';
    // Posting work for freelancers, and dealing with who takes it.
    case ManageMarket = 'market.manage';
    // What people can ask the company for, and deciding on all of it.
    case ManageRequests = 'requests.manage';
    // Writing the handbook and announcements, and seeing who read them.
    case ManageHandbook = 'handbook.manage';
    // What the company lends its people, and who has each.
    case ManageAssets = 'assets.manage';
    // The ERP section, when the company turned it on: the catalogue, rates
    // billed, quotes, statements of dues and payments.
    case ErpSales = 'erp.sales';
    // See everyone's expenses, approve them and pay them back.
    case ErpExpenses = 'erp.expenses';
    // Profit, and what an hour of each person costs the company.
    case ErpFinance = 'erp.finance';
    // Everyone's leave, attendance and advances, and how each works.
    case ErpPeople = 'erp.people';
    // Contracts, payroll and what everyone is paid.
    case ErpPayroll = 'erp.payroll';
    // Suppliers, purchases and what's in stock, for a company that sells
    // products.
    case ErpStock = 'erp.stock';
}
