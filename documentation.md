# AWS Secure Web Application Infrastructure  
Project Documentation

## 1. Overview
This document describes the complete architecture, security model, deployment process, monitoring strategy, and application implementation of the AWS-based secure web application project.

The main goals of the project were:

- Design a secure multi-tier cloud architecture.
- Implement strong isolation between public, application, and database layers.
- Deploy a minimal web application operating entirely in private networks.
- Implement AWS-native security controls (IAM, KMS, SG, WAF, CloudTrail, CloudWatch, GuardDuty, SecurityHub).
- Demonstrate secure credential usage using AWS Secrets Manager.
- Provide observability using CloudWatch, CloudTrail, and Athena.

---

## 2. High-Level Architecture

### 2.1 Architecture Summary

The architecture follows a classic three-tier model:

1. **Public Tier**
   - Application Load Balancer (ALB)
   - Internet Gateway (IGW)
   - NAT Gateway

2. **Application Tier (Private Subnets)**
   - Two EC2 instances, each in a different Availability Zone
   - No public IPs
   - IAM Instance Profile with restricted permissions
   - Access via AWS Systems Manager Session Manager (no SSH)

3. **Database Tier (Private Subnets)**
   - Amazon RDS MySQL (Multi-AZ deployment)
   - Encrypted storage
   - No public access, only reachable from Application Tier

Security, observability, and governance are implemented using:

- AWS WAF
- AWS IAM
- AWS Secrets Manager
- AWS Key Management Service (KMS)
- AWS CloudTrail
- Amazon CloudWatch (metrics, logs, dashboards)
- Amazon GuardDuty
- AWS Security Hub
- Amazon Simple Notification Service (SNS)

---

### 2.2 Architecture Diagram Placeholder
![Infrastructure Diagram](architecture/Infrastructure.png)

---

## 3. Networking

### 3.1 VPC
- CIDR: `10.0.0.0/16`
- Six subnets across two AZs:
  - 2× public subnets (ALB, NAT Gateway, IGW routes)
    - AZ A: `10.0.0.0/24`
    - AZ B: `10.0.1.0/24`
  - 2× private application subnets (EC2 application instances)
    - AZ A: `10.0.10.0/24`
    - AZ B: `10.0.11.0/24`
  - 2× private database subnets (RDS subnet group)
    - AZ A: `10.0.20.0/24`
    - AZ B: `10.0.21.0/24`
  
### 3.2 Rout Tables and Internet Access
Public Route Table
- Associated with: both public subnets
- Routes:
  - `0.0.0.0/0` → Internet Gateway (IGW)
Private Application Route Table
- Associated with: private app subnets
- Routes:
  - `0.0.0.0/0` → NAT Gateway
Private Database Route Table
- Associated with: private DB subnets
- Routes:
  - No route to internet
  - Only local VPC routing
This ensures:
- Only the ALB (and NAT Gateway) have direct access to the internet.
- Application servers can access the internet only via NAT (for OS updates, package installation, etc.).
- Database layer has no internet access. 

### 3.3 NAT Gateway
Two NAT Gateways are deployed - one in each public subnet.

This configuration follows AWS best practices for high availability:
- Each Availability Zone has its own NAT Gateway.
- Each private subnet uses the NAT Gateway in its local AZ.
- No cross-AZ dependencies exist for outbound internet access.

This design eliminates a common single point of failure: if one Availability Zone experiences an outage, private workloads in the other AZ retain outbound connectivity.  
Although this approach increases cost, it provides the highest resilience and aligns with production-grade architectures.

---

## 4. Security Architecture
The security model follows a defense-in-depth approach, with multiple independent layers controlling access and visibility.

### 4.1 Security Groups

**ALB Security Group**
- Inbound
  - TCP 80 (HTTP) from `0.0.0.0/0`
  - For production environment only TCP 443 from `0.0.0.0/0`
- Outbound
  - To EC2 Application SG only
Purpose: restrict incoming traffic to HTTP(S) and ensure ALB only talks to the app tier.  

**EC2 Security Group**
- Inbound
  - TCP 80 from ALB Security Group
- Outbound
  - TCP 3306 to RDS Security Group
No public inbound rules, no SSH, no RDP.  

**RDS Security Group**
- Inbound
  - TCP 3306 (MySQL) from EC2 Application SG
- Outbound
  - Default (no outbound internet routes due to subnet routing)
This ensures the database is reachable only from application instances.

### 4.2 IAM
- Attached to application EC2 instances, with:
  - `secretsmanager:GetSecretValue` for ONE specific secret  
  - `secretsmanager:DescribeSecret` for the same secret
  - `AmazonSSMManagedInstanceCore` managed policy for Session Manager connectivity

No other AWS resources can be modified or read by the instance.

### 4.3 Secret Management (AWS Secrets Manager)
The RDS credentials are stored in AWS Secrets Manager as a JSON object, for example:
```json
{
  "username": "admin",
  "password": "GENERATED_PASSWORD",
  "host": "project-db.xxxxxx.[REGION].rds.amazonaws.com",
  "dbname": "project_database"
}
```
The application:
- does not contain any credentials in source code,
- does not rely on .env files or manual configuration,
- always retrieves credentials at runtime from Secrets Manager using the IAM role.
This aligns with modern secret management best practices.

### 4.4 Encryption Strategy
**Encryption at Rest**
- RDS MySQL:
  - Enabled using KMS (e.g. `aws/rds` managed key).
- EBS Volumes for EC2:
  - Encrypted using KMS (e.g. `aws/ebs`).
- Secrets Manager:
  - Secrets encrypted with `aws/secretsmanager` KMS key.
- CloudTrail Logs:
  - Stored in S3 with KMS encryption and log file validation (SHA-256 + RSA signatures).

**Encryption in Transit**
- AWS SSM sessions are encrypted end-to-end.
- TLS can be configured between ALB and clients (using ACM certificates) – recommended as a future enhancement.
- MySQL traffic is limited to private subnets and protected by network isolation.

### 4.4 Administration
No SSH ports are open and no key pairs are used.
Instead:
- Administration is done using AWS Systems Manager Session Manager.
- Sessions can be logged to CloudWatch Logs or S3 (optional).
- This removes risks tied to SSH:
  - Lost keys,
  - Open SSH ports,
  - Bastion host misconfigurations.

### 4.5 Web Application Firewall (AWS WAF)

AWS WAF is deployed in front of the Application Load Balancer to provide Layer 7 protection against common web application attacks.  
The WAF is associated directly with the ALB and evaluates all incoming HTTP requests before they reach the application layer.

WAF configuration includes:

- AWS Managed Rules (Core rule set)
- SQL injection protection
- Cross-site scripting (XSS) protection
- Common known vulnerability patterns
- Anonymous IP list checks (Tor, proxies)
- Rules optimised for low false positives

The WAF acts as the first line of defense for the application layer, blocking malicious traffic before it reaches EC2 instances. All legitimate user traffic continues through the ALB to the Auto Scaling Group.

---

## 5. Database Layer

### 5.1 RDS MySQL
- MySQL Engine
- Storage Encryption enabled using KMS
- Multi-AZ enabled
- Disabled public accessibility
- Both private DB subnets are included in the DB Subnet Group
- Automated backups are enabled

### 5.2 Schema
```sql
CREATE TABLE fruits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fruit_name VARCHAR(100) NOT NULL,
    color VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

```sql
INSERT INTO fruits (fruit_name, color) VALUES
('Apple', 'red'),
('Strawberry', 'red'),
('Cherry', 'red'),
('Lemon', 'yellow'),
('Banana', 'yellow'),
('Pineapple', 'yellow'),
('Kiwi', 'green'),
('Lime', 'green'),
('Green Grapes', 'green'),
('Blueberry', 'blue'),
('Plum', 'purple'),
('Aronia', 'black');
```

![Database](screenshots/Database.png)
---

## 6. Application Layer
A minimal PHP application running on EC2 retrieves fruit color information from RDS based on user input and dynamically changes the webpage background to the selected color.  
Database credentials are fetched securely from AWS Secrets Manager using the EC2 instance IAM role.

### 6.1 Auto Scaling Group (ASG) and EC2 Instances

Instead of manually launching EC2 instances, the application layer is deployed using an Auto Scaling Group (ASG) based on a Launch Template.

This approach provides:

- Automatic provisioning of EC2 instances based on predefined configuration  
- Automatic replacement of failed instances  
- Automatic distribution of instances across Availability Zones  
- Guaranteed minimum capacity of two healthy EC2 instances  
- Seamless integration with the Application Load Balancer  

#### Auto Scaling Configuration

- **Minimum capacity:** 2  
- **Desired capacity:** 2  
- **Maximum capacity:** 3  
- **AZs:**  
  - Application Private Subnet AZ A
  - Application Private Subnet AZ B

If an EC2 instance becomes unhealthy or fails ALB health checks, the ASG automatically terminates it and launches a new instance from the template.

#### Launch Template

The Launch Template defines:

- Amazon Linux 2 AMI  
- Instance type (e.g. t3.micro)  
- IAM Instance Profile with Secrets Manager + SSM permissions  
- EC2 Application Security Group  
- Storage configuration  
- User Data script for web server installation  
- No public IP assignment  

#### User Data Script

The script below is provided as part of the Launch Template.  
It installs Apache, configures file permissions, and prepares the instance for the PHP application deployment:

```bash
#!/bin/bash
yum update -y
yum install -y httpd
service httpd start
chkconfig httpd on
groupadd www
usermod -a -G www ec2-user
chown -R root:www /var/www
chmod 2775 /var/www
find /var/www -type d -exec chmod 2775 {} +
find /var/www -type f -exec chmod 0664 {} +
```

### 6.2 Application Code (index.php)
```php
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';


use Aws\SecretsManager\SecretsManagerClient;
use Aws\Exception\AwsException;

$client = new Aws\SecretsManager\SecretsManagerClient([
    'version' => '2017-10-17',
    'region' => 'us-east-1',
]);

$secret_name = 'projekt-db-secret';

try {
    $result = $client->getSecretValue([
        'SecretId' => $secret_name,
    ]);
} catch (AwsException $e) {
    throw $e;
}

$secret = $result['SecretString'];
#echo $secret;
$secretv = json_decode($secret,true);

try {
        $dbhost = $secretv['host'];
        $dbname=$secretv['dbInstanceIdentifier'];
        $dbuser = $secretv['username'];
        $dbpass = $secretv['password'];
        $connect = new PDO(
"mysql:host=$dbhost;dbname=$dbname", $dbuser, $dbpass);
    }
   catch (PDOException $e) {
        echo "Error : " . $e->getMessage() . "<br/>";
        die();
    }
    $q = $connect->query("SELECT fruit_name, color FROM fruits;");
    $qresults = $q->fetchAll(\PDO::FETCH_ASSOC);
    foreach ($qresults as $r) {
            //foreach ($r as $key => $value){echo "$key => $value \n";}
            if(isset($_POST['fruit'])){
                if($_POST['fruit'] == $r['fruit_name']){
                        $background = $r['color'];
                }
            }
    }


?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Favorite Fruit</title>
    <!-- Bootstrap 5 -->
    <link
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet"
    />
<?php if(isset($background)){echo "<style>body {background-color: $background !important;} </style>";}?>
  </head>

  <body>
    <div class="position-absolute top-0 start-0 m-2 px-2 py-1 bg-white border rounded small fw-semibold">
      Server A
    </div>
    <div class="container py-5">
      <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
          <div class="card shadow-sm">
            <div class="card-body p-4 bg-primary-subtle">
              <h1 class="h4 mb-3">What’s your favorite fruit?</h1>

              <form  method="post">
<?php foreach ($qresults as $qres):
                  $fruit = $qres['fruit_name'];
                  $id = $fruit;
                  $label = ucfirst($fruit);
                ?>
                <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="fruit" id="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8')?>;" value="<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>">
                  <label class="form-check-label" for=<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
                </div>
                <?php endforeach; ?>
                <button type="submit" class="btn btn-primary">Submit</button>
              </form>

            </div>
          </div>
        </div>
      </div>
    </div>
  </body>
</html>


```

---

## 7. Load Balancing & High Availability
The Application Load Balancer distributes incoming HTTP traffic evenly across the two EC2 instances deployed in different Availability Zones.

Key configuration parameters:
- **Listener:** HTTP/80  
- **Target Group:** EC2 instances in AZ A and AZ B  
- **Health checks:** enabled (HTTP path `/`)  
- **Cross-AZ load balancing:** active  
- **WAF Web ACL:** attached to ALB for Layer 7 protection  

The screenshots below demonstrate that the ALB correctly alternates requests between the two backend servers.  
Each EC2 instance displays a different label in the top-left corner of the application page, making it easy to confirm which instance handled the request.

Load balancing behavior observed:

- **Server A responds**  
  (top-left label: Server A)  
  ![Server A](screenshots/AppStrawberry.png)

- **Server B responds**  
  (top-left label: Server B)  
  ![Server B](screenshots/AppApple.png)

- **Server A responds again**  
  (top-left laber: Server A)  
  ![Server A](screenshots/AppLemon.png)

This pattern confirms that:

- the ALB correctly performs round-robin distribution,
- both EC2 instances are healthy and registered in the target group,
- cross-AZ load balancing is functioning as expected,
- user traffic is consistently routed across multiple Availability Zones to improve resilience.

The Application Load Balancer is additionally protected by AWS WAF, which is attached at the ALB level.  
All inbound HTTP requests pass through the Web Application Firewall first. Malicious payloads matching SQLi/XSS signatures or violating managed rule sets are blocked before reaching the target group.

---

## 8. Monitoring, Logging & Security Visibility

### 8.1 CloudTrail
- CloudTrail is enabled for all management events.
- Logs are delivered to an encrypted S3 bucket (e.g. projekt-trail-bucket).
- Log file validation is enabled:
  - SHA-256 hash
  - RSA signature
- SNS can be configured to receive notifications when new logs are delivered.

CloudTrail provides a complete audit trail of:
- Console logins
- IAM changes
- EC2 start/stop/terminate
- RDS modifications
- Secrets Manager access
- Security Group edits

### 8.2 CloudWatch
CloudWatch is used for:
1. Metrics
- EC2: CPU, Network, Disk
- RDS: CPU, Connections, Free Storage
- ALB: Request count, 4xx/5xx rates, Latency
2. Logs
- System logs from EC2 (via CloudWatch Agent)
- Application logs (optional)
- SSM Session logs (optional)
3. Dashboards (optional)
- Single pane view of key metrics.
4. Alarms (optional)
- CPU too high
- ALB 5xx spikes
- RDS CPU or connection thresholds exceeded

CloudWatch Agent can be configured via Systems Manager Parameter Store, enabling centralized agent configuration.

![CloudWatch](screenshots/CloudWatch.png)

Amazon Athena used to query and analyze CloudTrail logs stored in the S3 logging bucket, enabling fast, serverless investigation of security and operational events.

![Athena](screenshots/Athena.png)

### 8.3 GuardDuty
GuardDuty provides continuous threat detection by analyzing:
- VPC Flow Logs
- CloudTrail logs
- DNS logs

Typical detections:
- Port scanning attempts
- Unusual API calls
- Suspicious IAM behavior
- Communication with known malicious IPs

GuardDuty findings can be surfaced in Security Hub and optionally trigger notifications or automated responses (e.g. via EventBridge + Lambda).

![GuardDuty](screenshots/GuardDuty.png)

### 8.4 AWS Security Hub
Security Hub aggregates findings from:
- GuardDuty
- IAM Access Analyzer (if used)
- Configuration checks
- Other security services

It runs automated checks against:
- CIS AWS Foundations Benchmark
- AWS Foundational Security Best Practices

This project environment can be evaluated to ensure:
- CloudTrail is enabled and configured properly.
- Logging is not publicly exposed.
- RDS is not publicly accessible.
- Security Groups are not overly permissive.

---

## 9. Application Overview
A lightweight PHP application demonstrates:
- secure credential management (Secrets Manager),
- secured DB connectivity (PDO + prepared statements),
- returning fruits by color,
- ALB routing between two instances,
- strong separation of tiers and encryption of all sensitive data.

---

## 10. Deployment Approach (High-Level)
This section summarizes how to recreate the environment from scratch.
1. Create VPC
- CIDR `10.0.0.0/16`
- Create 6 subnets across 2 AZs.
2. Attach Internet Gateway
- Create IGW and attach to VPC.
3. Create Route Tables
- Public RT → IGW
- Private App RT → NAT Gateway
- Private DB RT → local only
4. Create NAT Gateway
- In a public subnet with an Elastic IP.
5. Create Security Groups
- ALB SG, EC2 SG, RDS SG (as described in section 5.1).
6. Deploy RDS MySQL
- Use private DB subnet group.
- Disable public access.
- Enable encryption.
7. Store Credentials in Secrets Manager
- Create secret with JSON credentials.
- Note the SecretId.
8. Create IAM Role for EC2
- Attach SSM & Secrets policy.
9. Launch EC2 Instances
- In private app subnets.
- Attach IAM Instance Profile.
- Install Apache + PHP + AWS SDK.
- Deploy index.php.
10. Create ALB
- Internet-facing, listening on port 80.
- Target group with both EC2 instances.
11. Attach WAF to the ALB
- Layer 7 protection
12. Enable Monitoring & Security Services
- CloudTrail with S3 & validation.
- GuardDuty.
- Security Hub.
- CloudWatch metrics, logs, optional dashboards and alarms.
13. Test
- Access ALB DNS name.
- Verify app responses from both instances.
- Change color and verify results from database.
- Check CloudTrail / CloudWatch logs.

---

## 11. Limitations and Future Improvements
Current limitations:
- HTTP-only ALB (no TLS termination configured yet)
- Manual deployment (no Terraform/CloudFormation yet)

Possible improvements:
- Implement HTTPS using ACM and ALB.
- Add Infrastructure as Code (Terraform / CloudFormation).
- Configure EventBridge rules for critical security findings.
- Add CloudFront in front of ALB for caching and edge security.

---

## 12. Summary
This project presents a complete, realistic example of a secure AWS web application architecture, including:
- Segmented VPC design,
- Strong isolation between public, application, and database layers,
- Private-only EC2 and RDS,
- IAM least-privilege roles and secret access,
- Encrypted data at rest,
- Centralized logging and monitoring,
- Threat detection and compliance tools,
- And a functional application demonstrating all of the above.

The environment can be extended, automated, and hardened further, but already showcases a solid understanding of secure cloud architecture built with AWS-native services.