# AWS Secure Web Application Infrastructure

This repository contains a complete end-to-end Cloud Security Engineering project deployed on AWS.  
The environment demonstrates how to design, secure, and operate a production-style multi-tier cloud architecture.

## What’s Included
- Segmented VPC (public, private app, private DB)
- ALB load balancing across two EC2 instances in different AZs
- AWS WAF protecting the Application Load Balancer against common web exploits
- Private Amazon RDS MySQL with KMS encryption
- Secrets Manager for secure credential retrieval
- IAM least-privilege instance roles
- No SSH and no public EC2 access (SSM Session Manager only)
- CloudTrail, CloudWatch, GuardDuty, and Security Hub enabled
- Minimal PHP demo application querying data from RDS
- High-level and detailed documentation in Markdown

## Files
- `documentation.md` — full technical documentation  
- `app/index.php` — demo application  
- `database/fruits-table.sql` — initial database schema  
- `/architecture` — diagram source (place your .png/.drawio files here)  
- `/screenshots` — application screenshots

## How It Works
Traffic → WAF → ALB → Private EC2 → RDS  
Application retrieves DB credentials dynamically using Secrets Manager and IAM roles.  
Monitoring and logging are provided by CloudTrail, CloudWatch, GuardDuty, and Security Hub.

## Purpose
This project serves as example of:

- AWS security architecture  
- network isolation and segmentation  
- secure secret handling  
- encrypted databases  
- infrastructure observability  
- safe application deployment  
